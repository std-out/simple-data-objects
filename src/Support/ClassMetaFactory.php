<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Attributes\Computed;
use StdOut\SimpleDataObjects\Attributes\DataCollection as DataCollectionAttribute;
use StdOut\SimpleDataObjects\Attributes\Discriminator;
use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Hidden;
use StdOut\SimpleDataObjects\Attributes\IgnoreIfNull;
use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\Attributes\MapOutputName;
use StdOut\SimpleDataObjects\Attributes\MapPropertyName;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\Attributes\RejectUnknownKeys;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\Attributes\TransformKeys;
use StdOut\SimpleDataObjects\Attributes\UnknownEnumAsNull;
use StdOut\SimpleDataObjects\Attributes\WhenLoaded;
use StdOut\SimpleDataObjects\Attributes\WrapIn;
use StdOut\SimpleDataObjects\Attributes\XmlAttribute;
use StdOut\SimpleDataObjects\Attributes\XmlElement;
use StdOut\SimpleDataObjects\Attributes\XmlText;
use StdOut\SimpleDataObjects\Casts\EnumCast;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;
use StdOut\SimpleDataObjects\Concerns\WireableData;
use StdOut\SimpleDataObjects\Contracts\BindsToField;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\DataObject;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;

final class ClassMetaFactory
{
    public static function build(string $class): ClassMeta
    {
        try {
            return RuleInferrer::guarding($class, static fn (): ClassMeta => self::doBuild($class));
        } catch (\Throwable $e) {
            throw ConfigurationErrors::mark($e);
        }
    }

    private static function doBuild(string $class): ClassMeta
    {
        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();
        self::assertNamed($reflection);
        $inferRules = $reflection->getAttributes(InferRules::class) !== [];
        $unknownEnumAsNull = self::declaresInherited($reflection, UnknownEnumAsNull::class);

        $transformAttrs = $reflection->getAttributes(TransformKeys::class);
        $strategy = $transformAttrs !== [] ? $transformAttrs[0]->newInstance()->strategy : null;

        $pipeAttrs = $reflection->getAttributes(Pipe::class);
        $pipes = $pipeAttrs !== [] ? $pipeAttrs[0]->newInstance()->pipes : [];

        $discriminator = self::discriminator($reflection);

        if ($discriminator !== null && $pipes !== []) {
            throw new \InvalidArgumentException(
                "{$class}: #[Discriminator] and class-level #[Pipe] cannot be combined — declare pipes on the concrete subclasses instead.",
            );
        }

        $rejectUnknownKeys = self::declaresInherited($reflection, RejectUnknownKeys::class);

        $wrapAttrs = $reflection->getAttributes(WrapIn::class);
        $wrapIn = $wrapAttrs !== [] ? $wrapAttrs[0]->newInstance()->key : null;

        $computed = self::computedMethods($reflection, $strategy);

        if ($rejectUnknownKeys && $discriminator !== null) {
            throw new \InvalidArgumentException(
                "{$class}: #[RejectUnknownKeys] and #[Discriminator] cannot be combined — declare it on the concrete subclasses instead.",
            );
        }

        // No constructor: fall back to the class's own public typed properties
        // (plain property-declaration DTOs), hydrated via post-construction
        // assignment instead of constructor injection.
        if ($constructor === null) {
            $members = self::publicTypedProperties($reflection, []);
            $params = array_map(
                static fn (ReflectionProperty $p): ParameterMeta => self::matchAccess($class, self::buildParam($p, $strategy, $inferRules, $unknownEnumAsNull, viaConstructor: false)),
                $members,
            );

            self::assertNoFlattenWithRejectUnknownKeys($class, $params, $rejectUnknownKeys);
            self::assertSensitiveFieldsProtected($reflection, $params);
            self::assertSensitiveFieldsNotWired($class, $params);
            self::assertDistinctOutputKeys($class, $params, $computed);

            return new ClassMeta(
                $params,
                $pipes,
                hasConstructor: false,
                discriminatorField: $discriminator?->field,
                discriminatorMap: $discriminator->map ?? [],
                discriminatorFallback: $discriminator?->fallback,
                rejectUnknownKeys: $rejectUnknownKeys,
                wrapIn: $wrapIn,
                computed: $computed,
            );
        }

        $ctorParams = array_map(
            static fn (ReflectionParameter $p): ParameterMeta => self::matchAccess($class, self::buildParam($p, $strategy, $inferRules && ! $p->isVariadic(), $unknownEnumAsNull, viaConstructor: true)),
            $constructor->getParameters(),
        );

        if ($constructor->isVariadic()) {
            $ctorParams = self::splitVariadic($class, $ctorParams, $ctorParams[count($ctorParams) - 1]);
        }

        // Hybrid: a promoted property already surfaces as a constructor
        // parameter above, so exclude those names here — a non-promoted
        // parameter creates no property at all and can't collide.
        $ctorNames = array_map(static fn (ReflectionParameter $p): string => $p->getName(), $constructor->getParameters());
        $extraProps = self::publicTypedProperties($reflection, $ctorNames);

        $extraParams = array_map(
            static fn (ReflectionProperty $p): ParameterMeta => self::matchAccess($class, self::buildParam($p, $strategy, $inferRules, $unknownEnumAsNull, viaConstructor: false)),
            $extraProps,
        );

        $allParams = array_merge($ctorParams, $extraParams);

        self::assertNoFlattenWithRejectUnknownKeys($class, $allParams, $rejectUnknownKeys);
        self::assertSensitiveFieldsProtected($reflection, $allParams);
        self::assertSensitiveFieldsNotWired($class, $allParams);
        self::assertDistinctOutputKeys($class, $allParams, $computed);

        return new ClassMeta(
            $allParams,
            $pipes,
            discriminatorField: $discriminator?->field,
            discriminatorMap: $discriminator->map ?? [],
            discriminatorFallback: $discriminator?->fallback,
            rejectUnknownKeys: $rejectUnknownKeys,
            wrapIn: $wrapIn,
            computed: $computed,
        );
    }

    /** @param  ReflectionClass<object>  $reflection */
    private static function assertNamed(ReflectionClass $reflection): void
    {
        if ($reflection->isAnonymous()) {
            throw new \InvalidArgumentException(
                "An anonymous class cannot be a data class — declare the one in {$reflection->getFileName()}:{$reflection->getStartLine()} with a name.",
            );
        }
    }

    /**
     * @param  list<ParameterMeta>  $params
     * @return list<ParameterMeta>
     */
    private static function splitVariadic(string $class, array $params, ParameterMeta $variadic): array
    {
        $property = PrivateProperty::readable($class, $variadic->phpName);
        $params = [VariadicConstructor::marker($variadic), ...array_slice($params, 0, -1)];

        if ($property !== null) {
            $params[] = VariadicConstructor::output($variadic, self::buildParam($property, null, false, false, viaConstructor: false));
        }

        return $params;
    }

    private static function matchAccess(string $class, ParameterMeta $param): ParameterMeta
    {
        $changes = match (true) {
            ! PrivateProperty::isReadable($class, $param->phpName) => ['isHidden' => true, 'hiddenExcept' => []],
            ! $param->viaConstructor && ! PrivateProperty::isWritable($class, $param->phpName) => ['rules' => []] + OutputOnlyParameter::state($param->outputName),
            default => [],
        };

        return $changes === [] ? $param : ParameterMeta::__set_state($changes + get_object_vars($param));
    }

    /**
     * @param  ReflectionClass<object>  $reflection
     * @param  class-string  $attribute
     */
    private static function declaresInherited(ReflectionClass $reflection, string $attribute): bool
    {
        for ($r = $reflection; $r !== false; $r = $r->getParentClass()) {
            if ($r->getAttributes($attribute) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<ParameterMeta>  $params
     * @param  ReflectionClass<object>  $reflection
     */
    private static function assertSensitiveFieldsProtected(ReflectionClass $reflection, array $params): void
    {
        if (! array_any($params, static fn (ParameterMeta $p): bool => $p->isSensitive)) {
            return;
        }

        for ($r = $reflection; $r !== false; $r = $r->getParentClass()) {
            if (in_array(HasSensitiveFields::class, $r->getTraitNames(), true)) {
                return;
            }
        }

        throw new \InvalidArgumentException(
            "{$reflection->name}: #[Sensitive] fields require `use ".HasSensitiveFields::class.';` so serialize() and var_dump() cannot expose them.',
        );
    }

    /** @param  list<ParameterMeta>  $params */
    private static function assertSensitiveFieldsNotWired(string $class, array $params): void
    {
        $exposed = array_find($params, static fn (ParameterMeta $p): bool => $p->isSensitive && ! $p->isHidden);

        if ($exposed !== null && in_array(WireableData::class, class_uses_recursive($class), true)) {
            throw new \InvalidArgumentException(
                "{$class}: #[Sensitive] field '{$exposed->phpName}' would be readable in the browser through the Livewire snapshot — add #[Hidden] to it or drop the ".WireableData::class.' trait.',
            );
        }
    }

    /**
     * @param  ReflectionClass<object>  $reflection
     * @return array<string, string> method name => output key
     */
    private static function computedMethods(ReflectionClass $reflection, ?string $strategy): array
    {
        $computed = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $attrs = $method->getAttributes(Computed::class);

            if ($attrs === [] || $method->isStatic()) {
                continue;
            }

            if ($method->getNumberOfRequiredParameters() > 0) {
                throw new \InvalidArgumentException(
                    "{$reflection->getName()}::{$method->getName()}(): #[Computed] methods cannot require parameters.",
                );
            }

            $key = $attrs[0]->newInstance()->key
                ?? ($strategy !== null ? KeyTransformer::apply($method->getName(), $strategy) : $method->getName());

            $computed[$method->getName()] = $key;
        }

        return $computed;
    }

    /**
     * Two values written under one key overwrite each other in toArray(), so
     * from(toArray()) would come back with different data.
     *
     * @param  list<ParameterMeta>  $params
     * @param  array<string, string>  $computed  method name => output key
     */
    private static function assertDistinctOutputKeys(string $class, array $params, array $computed): void
    {
        $owners = [];

        foreach ($params as $param) {
            if (! $param->flatten && PrivateProperty::isReadable($class, $param->phpName)) {
                $owners[$param->outputName][] = "\${$param->phpName}";
            }
        }

        foreach ($computed as $method => $key) {
            $owners[$key][] = "{$method}()";
        }

        foreach ($owners as $key => $names) {
            if (count($names) > 1) {
                throw new \InvalidArgumentException("{$class}: output key '{$key}' is written by both ".implode(' and ', $names).'.');
            }
        }
    }

    /** @param list<ParameterMeta> $params */
    private static function assertNoFlattenWithRejectUnknownKeys(string $class, array $params, bool $rejectUnknownKeys): void
    {
        if ($rejectUnknownKeys && array_any($params, static fn (ParameterMeta $p): bool => $p->flatten)) {
            throw new \InvalidArgumentException(
                "{$class}: #[RejectUnknownKeys] and #[Flatten] cannot be combined — a flattened nested DTO consumes keys the parent doesn't know about.",
            );
        }
    }

    /**
     * Reads and validates #[Discriminator] so every configuration error is
     * caught at metadata-build time, never on a live hydration.
     *
     * @param  ReflectionClass<object>  $reflection
     */
    private static function discriminator(ReflectionClass $reflection): ?Discriminator
    {
        $attrs = $reflection->getAttributes(Discriminator::class);

        if ($attrs === []) {
            return null;
        }

        $class = $reflection->getName();

        if (! $reflection->isAbstract()) {
            throw new \InvalidArgumentException(
                "{$class}: #[Discriminator] requires an abstract class — a concrete class in the map would recurse into itself.",
            );
        }

        /** @var Discriminator $discriminator */
        $discriminator = $attrs[0]->newInstance();

        if ($discriminator->map === []) {
            throw new \InvalidArgumentException("{$class}: #[Discriminator] map cannot be empty.");
        }

        foreach ($discriminator->map as $target) {
            self::validateDiscriminatorTarget($class, $target);
        }

        if ($discriminator->fallback !== null) {
            self::validateDiscriminatorTarget($class, $discriminator->fallback);
        }

        return $discriminator;
    }

    private static function validateDiscriminatorTarget(string $class, mixed $target): void
    {
        if (! is_string($target) || ! class_exists($target)) {
            $given = is_string($target) ? "'{$target}'" : get_debug_type($target);

            throw new \InvalidArgumentException("{$class}: #[Discriminator] target {$given} is not an existing class.");
        }

        if (! is_subclass_of($target, $class)) {
            throw new \InvalidArgumentException("{$class}: #[Discriminator] target '{$target}' must extend {$class}.");
        }

        // An abstract target can only hydrate by dispatching further down —
        // without its own #[Discriminator] it would fail on every input.
        $targetReflection = new ReflectionClass($target);

        if ($targetReflection->isAbstract() && $targetReflection->getAttributes(Discriminator::class) === []) {
            throw new \InvalidArgumentException(
                "{$class}: #[Discriminator] target '{$target}' is abstract and must declare its own #[Discriminator].",
            );
        }
    }

    /**
     * @param  list<string>  $excludeNames
     * @param  ReflectionClass<object>  $reflection
     * @return list<ReflectionProperty>
     */
    private static function publicTypedProperties(ReflectionClass $reflection, array $excludeNames): array
    {
        return array_values(array_filter(
            $reflection->getProperties(ReflectionProperty::IS_PUBLIC),
            static fn (ReflectionProperty $p): bool => ! $p->isStatic()
                && $p->getType() !== null
                && ! in_array($p->getName(), $excludeNames, true),
        ));
    }

    private static function buildParam(ReflectionParameter|ReflectionProperty $parameter, ?string $strategy, bool $inferRules, bool $unknownEnumAsNull, bool $viaConstructor): ParameterMeta
    {
        $phpName = $parameter->getName();
        $hasDefault = $parameter instanceof ReflectionParameter
            ? $parameter->isDefaultValueAvailable()
            : $parameter->hasDefaultValue();

        [$inputNames, $outputName] = self::resolveNameMapping($parameter, $phpName, $strategy);

        $dataCollectionClass = null;
        $collectionAttrs = $parameter->getAttributes(DataCollectionAttribute::class);
        $castAttrs = $parameter->getAttributes(Cast::class);
        $flattenAttrs = $parameter->getAttributes(Flatten::class);

        if ($collectionAttrs !== []) {
            $dataCollectionClass = $collectionAttrs[0]->newInstance()->dataClass;

            if (! class_exists($dataCollectionClass)) {
                throw DataHydrationException::classNotFound($dataCollectionClass);
            }

            if (! is_subclass_of($dataCollectionClass, DataObject::class)) {
                throw DataHydrationException::notADataObject($dataCollectionClass);
            }

            if ($castAttrs !== []) {
                throw new \InvalidArgumentException(
                    "Parameter \"{$phpName}\": #[DataCollection] and #[Cast] cannot be combined.",
                );
            }

            if ($flattenAttrs !== []) {
                throw new \InvalidArgumentException(
                    "Parameter \"{$phpName}\": #[DataCollection] and #[Flatten] cannot be combined.",
                );
            }
        }

        if ($flattenAttrs !== [] && $castAttrs !== []) {
            throw new \InvalidArgumentException(
                "Parameter \"{$phpName}\": #[Flatten] and #[Cast] cannot be combined.",
            );
        }

        [$nestedDataClass, $enumClass, $isOptional] = TypeResolver::resolve($parameter);

        if ($flattenAttrs !== [] && $nestedDataClass === null) {
            throw new \InvalidArgumentException(
                "Parameter \"{$phpName}\": #[Flatten] requires a nested BaseData type.",
            );
        }

        if ($flattenAttrs !== [] && $isOptional) {
            throw new \InvalidArgumentException(
                "Parameter \"{$phpName}\": #[Flatten] and Optional cannot be combined — a flattened field has no single key to be absent.",
            );
        }

        if ($isOptional && $hasDefault) {
            throw new \InvalidArgumentException(
                "Parameter \"{$phpName}\": Optional cannot be combined with a default value — a missing key already resolves to Optional::missing().",
            );
        }

        $rulesAttrs = $parameter->getAttributes(Rules::class);
        $explicitRules = $rulesAttrs !== [] ? $rulesAttrs[0]->newInstance() : null;
        $pipeAttrs = $parameter->getAttributes(Pipe::class);
        $paramPipes = $pipeAttrs !== [] ? $pipeAttrs[0]->newInstance()->pipes : [];

        $whenLoadedAttrs = $parameter->getAttributes(WhenLoaded::class);

        $hiddenAttrs = $parameter->getAttributes(Hidden::class);
        $isHidden = $hiddenAttrs !== [];
        $hiddenExcept = $isHidden ? $hiddenAttrs[0]->newInstance()->except : [];

        $allowsNull = $parameter instanceof ReflectionParameter
            ? $parameter->allowsNull()
            : ($parameter->getType()?->allowsNull() ?? true);

        $unionScalars = $nestedDataClass !== null || $enumClass !== null ? self::unionScalars($parameter) : [];
        // Rules see the raw input: a cast or a scalar union member accepts values the declared class or type would not.
        $typedInput = $castAttrs === [] && $unionScalars === [];

        $rules = match (true) {
            $explicitRules !== null && ! $explicitRules->merge => $explicitRules->rules,
            $inferRules && $flattenAttrs !== [] && ! $allowsNull && ! $hasDefault => $explicitRules->rules ?? [],
            $inferRules => [
                ...RuleInferrer::forParameter($parameter, $allowsNull, $nestedDataClass, $enumClass, $dataCollectionClass, $isOptional, $typedInput),
                ...$explicitRules->rules ?? [],
            ],
            default => $explicitRules->rules ?? [],
        };

        return new ParameterMeta(
            phpName: $phpName,
            inputNames: $inputNames,
            outputName: $outputName,
            allowsNull: $allowsNull,
            hasDefault: $hasDefault,
            defaultValue: $hasDefault ? $parameter->getDefaultValue() : null,
            nestedDataClass: $nestedDataClass,
            enumClass: $enumClass,
            dataCollectionClass: $dataCollectionClass,
            isHidden: $isHidden,
            ignoreIfNull: $parameter->getAttributes(IgnoreIfNull::class) !== [],
            flatten: $parameter->getAttributes(Flatten::class) !== [],
            rules: $rules,
            caster: $castAttrs !== [] ? self::bindCaster($castAttrs[0]->newInstance()->caster, $parameter, $allowsNull) : null,
            pipes: $paramPipes,
            viaConstructor: $viaConstructor,
            whenLoadedRelation: $whenLoadedAttrs !== [] ? $whenLoadedAttrs[0]->newInstance()->relation : null,
            nestedRules: $typedInput ? RuleInferrer::cascade($nestedDataClass, $dataCollectionClass) : [],
            isOptional: $isOptional,
            hiddenExcept: $hiddenExcept,
            phpType: RuleInferrer::phpTypeName($parameter),
            xmlSource: self::xmlSource($parameter, $phpName, (string) $inputNames[0]),
            isSensitive: $parameter->getAttributes(Sensitive::class) !== [],
            scalarType: self::scalarType($parameter),
            unionScalars: $unionScalars,
            unknownEnumAsNull: $unknownEnumAsNull && $enumClass !== null && $allowsNull && $castAttrs === [],
        );
    }

    private static function scalarType(ReflectionParameter|ReflectionProperty $parameter): ?string
    {
        $type = $parameter->getType();

        return $type instanceof \ReflectionNamedType && in_array($type->getName(), ['int', 'float', 'string', 'bool'], true)
            ? $type->getName()
            : null;
    }

    /** @return list<string> */
    private static function unionScalars(ReflectionParameter|ReflectionProperty $parameter): array
    {
        $type = $parameter->getType();

        if (! $type instanceof \ReflectionUnionType) {
            return [];
        }

        $scalars = [];

        foreach ($type->getTypes() as $member) {
            if ($member instanceof \ReflectionNamedType && in_array($member->getName(), ['int', 'float', 'string', 'bool', 'true', 'false'], true)) {
                $scalars[] = $member->getName();
            }
        }

        return $scalars;
    }

    private static function bindCaster(CastsValue $caster, ReflectionParameter|ReflectionProperty $parameter, bool $allowsNull): CastsValue
    {
        return match (true) {
            $caster instanceof BindsToField => $caster->forField((string) $parameter->getDeclaringClass()?->getName(), $parameter->getName()),
            $caster instanceof EnumCast && ! $allowsNull => $caster->required(),
            default => $caster,
        };
    }

    private static function xmlSource(ReflectionParameter|ReflectionProperty $parameter, string $phpName, string $defaultName): ?string
    {
        $attribute = $parameter->getAttributes(XmlAttribute::class);
        $element = $parameter->getAttributes(XmlElement::class);
        $text = $parameter->getAttributes(XmlText::class);

        if (count($attribute) + count($element) + count($text) > 1) {
            throw new \InvalidArgumentException(
                "Parameter \"{$phpName}\": #[XmlAttribute], #[XmlElement] and #[XmlText] cannot be combined — a field reads from one place.",
            );
        }

        return match (true) {
            $attribute !== [] => '@'.($attribute[0]->newInstance()->name ?? $defaultName),
            $element !== [] => $element[0]->newInstance()->name,
            $text !== [] => '#text',
            default => null,
        };
    }

    /**
     * The output key is always appended as an extra input alias when it
     * diverges from the declared ones, so `from(toArray())` keeps working.
     *
     * @return array{0: list<string|int>, 1: string}
     */
    private static function resolveNameMapping(ReflectionParameter|ReflectionProperty $parameter, string $phpName, ?string $strategy): array
    {
        $mapAttrs = $parameter->getAttributes(MapPropertyName::class);
        $inputAttrs = $parameter->getAttributes(MapInputName::class);
        $outputAttrs = $parameter->getAttributes(MapOutputName::class);

        if ($mapAttrs !== [] && ($inputAttrs !== [] || $outputAttrs !== [])) {
            throw new \InvalidArgumentException(
                "Parameter \"{$phpName}\": #[MapPropertyName] cannot be combined with #[MapInputName]/#[MapOutputName] — use one or the other.",
            );
        }

        if ($mapAttrs !== []) {
            $inputNames = self::mappedInputs($mapAttrs[0]->newInstance()->inputs, $phpName);

            return [$inputNames, (string) $inputNames[0]];
        }

        $default = $strategy !== null ? KeyTransformer::apply($phpName, $strategy) : $phpName;

        $inputNames = $inputAttrs !== []
            ? self::mappedInputs($inputAttrs[0]->newInstance()->inputs, $phpName)
            : [$default];

        $outputName = $outputAttrs !== [] ? $outputAttrs[0]->newInstance()->output : $default;

        if (! in_array($outputName, $inputNames, true)) {
            $inputNames[] = $outputName;
        }

        return [$inputNames, $outputName];
    }

    /**
     * @param  list<string|int>  $inputs
     * @return list<string|int>
     */
    private static function mappedInputs(array $inputs, string $phpName): array
    {
        if ($inputs === []) {
            throw new \InvalidArgumentException("Parameter \"{$phpName}\": name-mapping attribute requires at least one input name.");
        }

        return $inputs;
    }
}
