<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\ValuePipe;

final class ParameterMeta
{
    /**
     * True when hydration needs no transformation at all — the raw input
     * value is used as-is, letting the hot path skip ValueCaster entirely.
     */
    public readonly bool $isPlain;

    /**
     * True for a constructor default that holds an object built by `new`:
     * PHP builds it again for every call, so hydration must not reuse one.
     */
    public readonly bool $hasObjectDefault;

    /** @var array<string, array<string, \ReflectionParameter>> */
    private static array $defaultReaders = [];

    /**
     * @param  list<string|int>  $inputNames  Accepted input keys, tried in order — first present wins.
     * @param  class-string|null  $nestedDataClass
     * @param  class-string|null  $enumClass
     * @param  class-string|null  $dataCollectionClass
     * @param  array<mixed>  $rules
     */
    public function __construct(
        public readonly string $phpName,
        public readonly array $inputNames,
        public readonly string $outputName,
        public readonly bool $allowsNull,
        public readonly bool $hasDefault,
        public readonly mixed $defaultValue,
        public readonly ?string $nestedDataClass,
        public readonly ?string $enumClass,
        public readonly ?string $dataCollectionClass,
        public readonly bool $isHidden,
        public readonly bool $ignoreIfNull,
        public readonly bool $flatten,
        public readonly array $rules,
        public readonly ?CastsValue $caster,
        /** @var list<class-string<ValuePipe>> */
        public readonly array $pipes = [],
        public readonly bool $viaConstructor = true,
        public readonly ?string $whenLoadedRelation = null,
        /** @var array<string, array<mixed>> */
        public readonly array $nestedRules = [],
        public readonly bool $isOptional = false,
        /** @var list<string> */
        public readonly array $hiddenExcept = [],
        public readonly ?string $phpType = null,
        /** `@name` for an attribute, `#text` for the element's text, otherwise a child element name. */
        public readonly ?string $xmlSource = null,
        public readonly bool $isSensitive = false,
        public readonly ?string $scalarType = null,
        /** @var list<string> scalar members (int, float, string, bool, true, false) of a union with a data or enum class */
        public readonly array $unionScalars = [],
        public readonly bool $unknownEnumAsNull = false,
    ) {
        $this->isPlain = $caster === null
            && $nestedDataClass === null
            && $enumClass === null
            && $dataCollectionClass === null
            && $pipes === [];
        $this->hasObjectDefault = $hasDefault && $viaConstructor && self::holdsObject($defaultValue);
    }

    /** @param  class-string  $class */
    public function freshDefault(string $class): mixed
    {
        return (self::$defaultReaders[$class][$this->phpName] ??= new \ReflectionParameter([$class, '__construct'], $this->phpName))->getDefaultValue();
    }

    private static function holdsObject(mixed $value): bool
    {
        return is_array($value)
            ? array_any($value, self::holdsObject(...))
            : is_object($value) && ! $value instanceof \UnitEnum;
    }

    /** A value the union already accepts as one of its scalar members is kept as it is, as the constructor would. */
    public function acceptsAsScalar(#[\SensitiveParameter] mixed $value): bool
    {
        foreach ($this->unionScalars as $type) {
            $accepted = match ($type) {
                'int' => \is_int($value),
                'float' => \is_float($value) || \is_int($value),
                'string' => \is_string($value),
                'bool' => \is_bool($value),
                'true' => $value === true,
                default => $value === false,
            };

            if ($accepted) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        // Older caches only have a single 'inputName' — reuse it as both.
        $inputNames = $state['inputNames'] ?? [$state['inputName']];
        $outputName = $state['outputName'] ?? $state['inputName'] ?? $inputNames[0];

        return new self(
            phpName: $state['phpName'],
            inputNames: $inputNames,
            outputName: $outputName,
            allowsNull: $state['allowsNull'],
            hasDefault: $state['hasDefault'],
            defaultValue: $state['defaultValue'],
            nestedDataClass: $state['nestedDataClass'],
            enumClass: $state['enumClass'],
            dataCollectionClass: $state['dataCollectionClass'],
            isHidden: $state['isHidden'],
            ignoreIfNull: $state['ignoreIfNull'],
            flatten: $state['flatten'],
            rules: $state['rules'],
            caster: $state['caster'],
            pipes: $state['pipes'] ?? [],
            viaConstructor: $state['viaConstructor'] ?? true,
            whenLoadedRelation: $state['whenLoadedRelation'] ?? null,
            nestedRules: $state['nestedRules'] ?? [],
            isOptional: $state['isOptional'] ?? false,
            hiddenExcept: $state['hiddenExcept'] ?? [],
            phpType: $state['phpType'] ?? null,
            xmlSource: $state['xmlSource'] ?? null,
            isSensitive: $state['isSensitive'] ?? false,
            scalarType: $state['scalarType'] ?? null,
            unionScalars: $state['unionScalars'] ?? [],
            unknownEnumAsNull: $state['unknownEnumAsNull'] ?? false,
        );
    }
}
