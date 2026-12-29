<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use Closure;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\HydrationResult;

/**
 * Compiles a specialized hydration closure per data class: plain parameters
 * become inline array reads, everything else (casts, enums, nested DTOs,
 * collections, pipes) delegates to the regular runtime via the captured
 * ParameterMeta list — so behavior is identical to the interpreted path,
 * minus the per-parameter dispatch overhead.
 *
 * Generated code is assembled ONLY from reflection metadata: class names are
 * valid identifiers by definition, and input names (the only free-form
 * strings, e.g. from #[MapPropertyName]) are embedded via var_export().
 */
final class HydratorCompiler
{
    /**
     * @internal Read directly by BaseData::from() for speed — do not mutate.
     *
     * @var array<class-string, Closure(array<mixed>): object>
     */
    public static array $hydrators = [];

    /**
     * Argument-list resolvers for the lazy-ghost path: same generated
     * expressions as the hydrators, but returning the constructor arguments
     * instead of the instance (a ghost initializes itself via __construct).
     *
     * @internal Read directly by BaseData::fromLazy() — do not mutate.
     *
     * @var array<class-string, Closure(array<mixed>): array<mixed>>
     */
    public static array $argResolvers = [];

    /**
     * Populators for constructor-less classes: assign properties onto an
     * already-constructed instance (used for the lazy-ghost path and for
     * with(), since there's no constructor to inject arguments through).
     * Bound to the class scope so readonly property writes are legal.
     *
     * @internal Read directly by BaseData::fromLazy() and BaseData::with() — do not mutate.
     *
     * @var array<class-string, Closure(array<mixed>, object): void>
     */
    public static array $populators = [];

    /**
     * Compiled separately from $hydrators, so from()/tryFrom() never pay for
     * a feature they don't use.
     *
     * @internal Read directly by BaseData::fromResult() for speed — do not mutate.
     *
     * @var array<class-string, Closure(array<mixed>): HydrationResult<BaseData>>
     */
    public static array $collectingHydrators = [];

    /**
     * @internal Read directly by BaseData's validating factories — do not mutate.
     *
     * @var array<class-string, Closure(array<mixed>): object>
     */
    public static array $pipelessHydrators = [];

    /**
     * @internal Read directly by BaseData::fromValidatedResult() — do not mutate.
     *
     * @var array<class-string, Closure(array<mixed>): HydrationResult<BaseData>>
     */
    public static array $pipelessCollectingHydrators = [];

    /** @param class-string $class */
    public static function compile(string $class): Closure
    {
        // Reachable with a caller-supplied class via TypedDataCollection::of()
        if (! is_subclass_of($class, BaseData::class)) {
            throw new \InvalidArgumentException("{$class} must extend ".BaseData::class.' to be hydrated.');
        }

        // get() may already have restored a persisted closure from the file cache
        $meta = MetadataRegistry::get($class);

        if (isset(self::$hydrators[$class])) {
            return self::$hydrators[$class];
        }

        // Not "unused": the eval'd source below contains a literal
        // `use ($p, $pipes)` — these names are captured by reference to the
        // generated closure, not read directly in this method.
        $p = $meta->parameters;
        $pipes = $meta->pipes;

        $fn = eval('declare(strict_types=1); return '.self::generate($class, $meta).';');

        // Any direct property assignment (constructor-less, or a hybrid
        // class's extra properties) may target a readonly property, which
        // requires the closure to be bound to the class scope to write.
        $needsBinding = ! $meta->hasConstructor || $meta->hasExtraProperties;

        return self::$hydrators[$class] = $needsBinding ? Closure::bind($fn, null, $class) : $fn;
    }

    /** @param class-string $class */
    public static function compileArgs(string $class): Closure
    {
        $meta = MetadataRegistry::get($class);

        // Not "unused": the eval'd source below contains a literal
        // `use ($p, $pipes)` — these names are captured by reference to the
        // generated closure, not read directly in this method.
        $p = $meta->parameters;
        $pipes = $meta->pipes;

        return self::$argResolvers[$class] = eval('declare(strict_types=1); return '.self::generateArgs($class, $meta).';');
    }

    /**
     * @param  class-string  $class
     * @return Closure(array<mixed>, object): void
     */
    public static function compilePopulate(string $class): Closure
    {
        $meta = MetadataRegistry::get($class);

        // Not "unused": the eval'd source below contains a literal
        // `use ($p, $pipes)` — these names are captured by reference to the
        // generated closure, not read directly in this method.
        $p = $meta->parameters;
        $pipes = $meta->pipes;

        $fn = eval('declare(strict_types=1); return '.self::generatePopulate($class, $meta).';');

        return self::$populators[$class] = Closure::bind($fn, null, $class);
    }

    /** @param class-string $class */
    public static function compileCollecting(string $class): Closure
    {
        $meta = MetadataRegistry::get($class);

        if (isset(self::$collectingHydrators[$class])) {
            return self::$collectingHydrators[$class];
        }

        // $p/$pipes are captured by the eval'd closure's `use()`, not read directly here.
        $p = $meta->parameters;
        $pipes = $meta->pipes;

        $fn = eval('declare(strict_types=1); return '.self::generateCollecting($class, $meta).';');

        $needsBinding = ! $meta->hasConstructor || $meta->hasExtraProperties;

        return self::$collectingHydrators[$class] = $needsBinding ? Closure::bind($fn, null, $class) : $fn;
    }

    /**
     * Hydrates input the validating factories already piped, so pipes do not
     * run twice. Compiled on first use, only for classes with pipes.
     *
     * @param  class-string  $class
     * @return Closure(array<mixed>): object
     */
    public static function compilePipeless(string $class): Closure
    {
        $meta = MetadataRegistry::get($class)->withoutPipes();
        $p = $meta->parameters;
        $pipes = $meta->pipes;

        $fn = eval('declare(strict_types=1); return '.self::generate($class, $meta).';');

        return self::$pipelessHydrators[$class] = self::bindForAssignments($fn, $meta, $class);
    }

    /**
     * @param  class-string  $class
     * @return Closure(array<mixed>): HydrationResult<BaseData>
     */
    public static function compilePipelessCollecting(string $class): Closure
    {
        $meta = MetadataRegistry::get($class)->withoutPipes();
        $p = $meta->parameters;
        $pipes = $meta->pipes;

        $fn = eval('declare(strict_types=1); return '.self::generateCollecting($class, $meta).';');

        return self::$pipelessCollectingHydrators[$class] = self::bindForAssignments($fn, $meta, $class);
    }

    public static function flush(): void
    {
        self::$hydrators = [];
        self::$argResolvers = [];
        self::$populators = [];
        self::$collectingHydrators = [];
        self::$pipelessHydrators = [];
        self::$pipelessCollectingHydrators = [];
    }

    private static function bindForAssignments(Closure $fn, ClassMeta $meta, string $class): Closure
    {
        return ! $meta->hasConstructor || $meta->hasExtraProperties ? Closure::bind($fn, null, $class) : $fn;
    }

    /**
     * Returns the closure source expression. Expects `$p` (parameter list),
     * `$pipes`, and `$meta` (for #[Discriminator] dispatchers) in the
     * evaluating scope.
     *
     * @internal also used by MetadataRegistry to persist compiled code
     */
    public static function generate(string $class, ClassMeta $meta): string
    {
        // A #[Discriminator] class never hydrates itself — its "hydrator"
        // dispatches to the concrete subclass's own compiled hydrator.
        if ($meta->discriminatorField !== null) {
            $classExport = var_export($class, true);
            $field = var_export($meta->discriminatorField, true);

            return <<<PHP
            static function (#[\\SensitiveParameter] array \$d) use (\$meta): \\{$class} {
                \$c = \$meta->resolveDiscriminatedClass(\$d) ?? throw \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::unresolvedDiscriminator({$classExport}, {$field}, \$d[{$field}] ?? null);
                return \$c::from(\$d);
            }
            PHP;
        }

        $rejection = VariadicConstructor::rejectingHydrator($class, $meta);

        if ($rejection !== null) {
            return $rejection;
        }

        if (! $meta->hasConstructor) {
            $unknownCheck = self::buildUnknownKeysCheck($class, $meta);
            $body = self::buildPropertyAssignments($class, $meta);

            return <<<PHP
            static function (#[\\SensitiveParameter] array \$d) use (\$p, \$pipes): \\{$class} {
            {$unknownCheck}    \$o = new \\{$class}();
            {$body}    return \$o;
            }
            PHP;
        }

        $unknownCheck = self::buildUnknownKeysCheck($class, $meta);
        [$body, $argList] = self::buildParts($class, $meta);
        $new = RestrictedConstructor::newExpression($class, $argList);
        $scrub = "    } catch (\\Throwable \$e) {\n"
            ."        throw \\StdOut\\SimpleDataObjects\\Support\\Redactor::scrubConstructorArguments(\$e, \\{$class}::class);\n"
            ."    }\n";

        if ($meta->hasExtraProperties) {
            $extraBody = self::buildPropertyAssignments($class, $meta, includePipesPrelude: false);

            return <<<PHP
            static function (#[\\SensitiveParameter] array \$d) use (\$p, \$pipes): \\{$class} {
            {$unknownCheck}{$body}    try {
                    \$o = {$new};
            {$scrub}{$extraBody}    return \$o;
            }
            PHP;
        }

        return <<<PHP
        static function (#[\\SensitiveParameter] array \$d) use (\$p, \$pipes): \\{$class} {
        {$unknownCheck}{$body}    try {
                return {$new};
        {$scrub}}
        PHP;
    }

    /**
     * Same expressions as generate(), returning the argument list instead of
     * the constructed instance — for lazy-ghost initializers of
     * constructor-based classes.
     */
    private static function generateArgs(string $class, ClassMeta $meta): string
    {
        $rejection = VariadicConstructor::rejectingHydrator($class, $meta);

        if ($rejection !== null) {
            return $rejection;
        }

        $unknownCheck = self::buildUnknownKeysCheck($class, $meta);
        [$body, $argList] = self::buildParts($class, $meta);

        return <<<PHP
        static function (#[\\SensitiveParameter] array \$d) use (\$p, \$pipes): array {
        {$unknownCheck}{$body}    return [{$argList}];
        }
        PHP;
    }

    /**
     * Property-assignment equivalent of generate()/generateArgs() for
     * constructor-less classes: assigns onto an already-constructed instance
     * instead of returning either an instance or an argument list. Used for
     * the lazy-ghost path and with().
     */
    private static function generatePopulate(string $class, ClassMeta $meta): string
    {
        $unknownCheck = self::buildUnknownKeysCheck($class, $meta);
        $body = self::buildPropertyAssignments($class, $meta);

        return <<<PHP
        static function (#[\\SensitiveParameter] array \$d, \\{$class} \$o) use (\$p, \$pipes): void {
        {$unknownCheck}{$body}}
        PHP;
    }

    /**
     * #[RejectUnknownKeys]: checked against the caller's raw input, before
     * pipes or per-field extraction run. Empty string when unused.
     */
    private static function buildUnknownKeysCheck(string $class, ClassMeta $meta): string
    {
        if (! $meta->rejectUnknownKeys) {
            return '';
        }

        $classExport = var_export($class, true);
        $knownKeys = var_export($meta->knownKeys(), true);

        return "    if (\$u = \\array_diff_key(\$d, {$knownKeys})) {\n"
            ."        throw \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::unknownKeys({$classExport}, \\array_keys(\$u));\n"
            ."    }\n";
    }

    /**
     * The single source of hydration-argument semantics — both closure
     * flavors are assembled from this output.
     *
     * @return array{0: string, 1: string} pipeline body and argument list
     */
    private static function buildParts(string $class, ClassMeta $meta): array
    {
        $classExport = var_export($class, true);
        $body = '';

        if ($meta->pipes !== []) {
            $body .= "    \$d = \\StdOut\\SimpleDataObjects\\Support\\PipelineRunner::run(\$d, {$classExport}, \$pipes);\n";
        }

        $args = [];

        foreach ($meta->parameters as $i => $param) {
            // Hybrid classes: extra (non-constructor) properties are assigned
            // separately by buildPropertyAssignments(), not part of this arg list.
            if (! $param->viaConstructor || OutputOnlyParameter::is($param)) {
                continue;
            }

            // #[Flatten] consumes the whole input array (nested class enforced at build time)
            if ($param->flatten) {
                $args[] = self::flattenRead($i, $param, $classExport);

                continue;
            }

            $f = self::fieldAccessExpr($i, $param, $classExport, $body);

            // Missing key and explicit null both resolve to null — ?? is exact here,
            // but only for a single name: with aliases, $d[null] would read the "" key.
            if (count($param->inputNames) === 1 && $param->isPlain && $param->allowsNull && ! $param->isOptional && (! $param->hasDefault || $param->defaultValue === null)) {
                $args[] = self::plainRead($i, $param, "\$d[{$f['key']}] ?? null");

                continue;
            }

            $args[] = "{$f['presence']} ? {$f['present']} : {$f['absent']}";
        }

        $argList = $args === [] ? '' : "\n        ".implode(",\n        ", $args).",\n    ";

        return [$body, $argList];
    }

    /**
     * A single name compiles to the same literal-key codegen as before
     * (zero overhead); aliases compile to a "first present key wins"
     * ternary chain, materialized once into a `$k{i}` local.
     *
     * @param  list<string|int>  $names
     * @return array{0: string, 1: string} key expression, presence-check expression
     */
    private static function resolveKeyExpr(int $i, array $names, string &$body): array
    {
        if (count($names) === 1) {
            $key = var_export($names[0], true);

            return [$key, "\\array_key_exists({$key}, \$d)"];
        }

        $expr = 'null';

        foreach (array_reverse($names) as $name) {
            $nameExport = var_export($name, true);
            $expr = "\\array_key_exists({$nameExport}, \$d) ? {$nameExport} : ({$expr})";
        }

        $var = "\$k{$i}";
        $body .= "    {$var} = {$expr};\n";

        return [$var, "{$var} !== null"];
    }

    private static function defaultRead(int $i, ParameterMeta $param, string $classExport): string
    {
        return $param->hasObjectDefault ? "\$p[{$i}]->freshDefault({$classExport})" : "\$p[{$i}]->defaultValue";
    }

    private static function flattenRead(int $i, ParameterMeta $param, string $classExport): string
    {
        $cast = $param->isSensitive
            ? "\\StdOut\\SimpleDataObjects\\Support\\ValueCaster::castSensitive(\$p[{$i}], \$d, {$classExport})"
            : "\\StdOut\\SimpleDataObjects\\Support\\ValueCaster::cast(\$p[{$i}], \$d)";

        if (! $param->allowsNull && ! $param->hasDefault) {
            return $cast;
        }

        return "(\\StdOut\\SimpleDataObjects\\Support\\ValueCaster::flattenAbsent(\$p[{$i}], \$d) ? ".self::flattenAbsentValue($i, $param, $classExport)." : {$cast})";
    }

    private static function flattenAbsentValue(int $i, ParameterMeta $param, string $classExport): string
    {
        return $param->hasDefault ? self::defaultRead($i, $param, $classExport) : 'null';
    }

    /** Message that replaces every error of a #[Sensitive] field, so its value cannot leak through errors(). */
    private static function sensitiveError(ParameterMeta $param, string $classExport): string
    {
        $field = var_export((string) $param->inputNames[0], true);

        return "\\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::invalidSensitiveValue({$classExport}, {$field})->getMessage()";
    }

    private static function plainRead(int $i, ParameterMeta $param, string $read): string
    {
        if ($param->scalarType === null) {
            return $read;
        }

        $v = "\$s{$i}";
        $check = match ($param->scalarType) {
            'int' => "\\is_int({$v} = {$read})",
            'float' => "(\\is_float({$v} = {$read}) && {$v} - {$v} === 0.0) || \\is_int({$v})",
            'string' => "\\is_string({$v} = {$read})",
            default => "\\is_bool({$v} = {$read})",
        };
        $nullable = $param->allowsNull ? " || {$v} === null" : '';
        $field = var_export((string) $param->inputNames[0], true);

        return "({$check}{$nullable} ? {$v} : \\StdOut\\SimpleDataObjects\\Support\\ScalarCoercion::coerce({$v}, '{$param->scalarType}', {$field}))";
    }

    /**
     * Shared per-parameter pieces: the hot path inlines them into a ternary,
     * the collecting path wraps them in try/catch.
     *
     * @return array{key: string, presence: string, present: string, absent: string, missingKey: string}
     */
    private static function fieldAccessExpr(int $i, ParameterMeta $param, string $classExport, string &$body): array
    {
        [$key, $presence] = self::resolveKeyExpr($i, $param->inputNames, $body);

        $present = match (true) {
            $param->isPlain => self::plainRead($i, $param, "\$d[{$key}]"),
            $param->isSensitive => "\\StdOut\\SimpleDataObjects\\Support\\ValueCaster::castSensitive(\$p[{$i}], \$d[{$key}], {$classExport})",
            default => "\\StdOut\\SimpleDataObjects\\Support\\ValueCaster::cast(\$p[{$i}], \$d[{$key}])",
        };

        $missingKey = var_export($param->inputNames[0], true);

        $absent = match (true) {
            $param->isOptional => '\\StdOut\\SimpleDataObjects\\Optional::missing()',
            $param->hasDefault => self::defaultRead($i, $param, $classExport),
            $param->allowsNull => 'null',
            default => "throw \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::missingField({$classExport}, {$missingKey})",
        };

        return ['key' => $key, 'presence' => $presence, 'present' => $present, 'absent' => $absent, 'missingKey' => $missingKey];
    }

    /**
     * Statement-based equivalent of buildParts() for constructor-less classes
     * and for the extra (non-constructor) properties of a hybrid class:
     * assigns each property directly (`$o->prop = ...;`) instead of building
     * a constructor argument list.
     *
     * $includePipesPrelude is false only when the caller (generate()'s hybrid
     * branch) already ran class-level pipes once via buildParts() against the
     * same $d — every other caller needs it, including the standalone
     * populate closure used by fromLazy(), which never sees a pre-transformed
     * $d of its own.
     */
    private static function buildPropertyAssignments(string $class, ClassMeta $meta, bool $includePipesPrelude = true): string
    {
        $classExport = var_export($class, true);
        $body = '';

        if ($includePipesPrelude && $meta->pipes !== []) {
            $body .= "    \$d = \\StdOut\\SimpleDataObjects\\Support\\PipelineRunner::run(\$d, {$classExport}, \$pipes);\n";
        }

        foreach ($meta->parameters as $i => $param) {
            // Hybrid classes: constructor-sourced parameters are handled by
            // buildParts(), not here.
            if ($param->viaConstructor) {
                continue;
            }

            [$open, $close] = SetHook::redactedWrite($class, $param, self::propertyWrite($class, $param));

            // #[Flatten] consumes the whole input array (nested class enforced at build time)
            if ($param->flatten) {
                $body .= $open.self::flattenRead($i, $param, $classExport).$close;

                continue;
            }

            $f = self::fieldAccessExpr($i, $param, $classExport, $body);

            // Missing key and explicit null both resolve to null — ?? is exact here.
            // Only safe for a single accepted name; see resolveKeyExpr().
            if (count($param->inputNames) === 1 && $param->isPlain && $param->allowsNull && ! $param->isOptional && (! $param->hasDefault || $param->defaultValue === null)) {
                $body .= $open.self::plainRead($i, $param, "\$d[{$f['key']}] ?? null").$close;

                continue;
            }

            $body .= "{$open}{$f['presence']} ? {$f['present']} : {$f['absent']}{$close}";
        }

        return $body;
    }

    /** @return array{0: string, 1: string} */
    private static function propertyWrite(string $class, ParameterMeta $param): array
    {
        $owner = PrivateProperty::setterOwner($class, $param->phpName);

        return $owner === null
            ? ["    \$o->{$param->phpName} = ", ";\n"]
            : ["    \\StdOut\\SimpleDataObjects\\Support\\PrivateProperty::write(\$o, \\{$owner}::class, ['{$param->phpName}' => ", "]);\n"];
    }

    /**
     * Error-accumulating counterpart of generate(): returns a HydrationResult
     * instead of an instance or a thrown exception.
     *
     * @internal also used by BaseData::fromResult()
     */
    public static function generateCollecting(string $class, ClassMeta $meta): string
    {
        $resultClass = '\\StdOut\\SimpleDataObjects\\HydrationResult';

        // Same dispatch as generate(), but an unresolved discriminator is a failed result, not a throw.
        if ($meta->discriminatorField !== null) {
            $classExport = var_export($class, true);
            $field = var_export($meta->discriminatorField, true);

            return <<<PHP
            static function (#[\\SensitiveParameter] array \$d) use (\$meta): {$resultClass} {
                \$c = \$meta->resolveDiscriminatedClass(\$d);
                if (\$c === null) {
                    return {$resultClass}::failure([{$field} => \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::unresolvedDiscriminator({$classExport}, {$field}, \$d[{$field}] ?? null)->getMessage()]);
                }
                return \$c::fromResult(\$d);
            }
            PHP;
        }

        $rejection = VariadicConstructor::rejectingHydrator($class, $meta);

        if ($rejection !== null) {
            return $rejection;
        }

        $unknownCheck = self::buildCollectingUnknownCheck($class, $meta);

        if (! $meta->hasConstructor) {
            $fields = self::buildCollectingPropertyAssignments($class, $meta);

            return <<<PHP
            static function (#[\\SensitiveParameter] array \$d) use (\$p, \$pipes): {$resultClass} {
                \$errors = [];
            {$unknownCheck}    \$o = new \\{$class}();
            {$fields}    return \$errors === [] ? {$resultClass}::success(\$o) : {$resultClass}::failure(\$errors);
            }
            PHP;
        }

        [$pipelineBlock, $guardedFieldBody, $argList] = self::buildCollectingParts($class, $meta);
        $new = RestrictedConstructor::newExpression($class, $argList);
        $constructorError = SetHook::constructorError($class, $meta);

        if ($meta->hasExtraProperties) {
            // The extra properties are read before construction too, so their errors are reported with the constructor's.
            $extraFields = self::buildCollectingPropertyAssignments($class, $meta, includePipesPrelude: false, intoArray: true);

            if ($meta->pipes !== []) {
                $extraFields = "    if (\$pipelineOk) {\n{$extraFields}    }\n";
            }

            $extraAssignments = self::buildCollectingExtraAssignments($class, $meta);

            return <<<PHP
            static function (#[\\SensitiveParameter] array \$d) use (\$p, \$pipes): {$resultClass} {
                \$errors = [];
                \$x = [];
            {$unknownCheck}{$pipelineBlock}{$guardedFieldBody}{$extraFields}    if (\$errors !== []) {
                    return {$resultClass}::failure(\$errors);
                }
                try {
                    \$o = {$new};
                } catch (\\Throwable \$e) {
                    \\StdOut\\SimpleDataObjects\\Support\\ConfigurationErrors::rethrowFromConstructor(\$e, \\{$class}::class);
                    return {$resultClass}::failure(['\$construct' => \\StdOut\\SimpleDataObjects\\Support\\Redactor::forConstructorError({$constructorError})]);
                }
            {$extraAssignments}    return \$errors === [] ? {$resultClass}::success(\$o) : {$resultClass}::failure(\$errors);
            }
            PHP;
        }

        return <<<PHP
        static function (#[\\SensitiveParameter] array \$d) use (\$p, \$pipes): {$resultClass} {
            \$errors = [];
        {$unknownCheck}{$pipelineBlock}{$guardedFieldBody}    if (\$errors !== []) {
                return {$resultClass}::failure(\$errors);
            }
            try {
                return {$resultClass}::success({$new});
            } catch (\\Throwable \$e) {
                \\StdOut\\SimpleDataObjects\\Support\\ConfigurationErrors::rethrowFromConstructor(\$e, \\{$class}::class);
                return {$resultClass}::failure(['\$construct' => \\StdOut\\SimpleDataObjects\\Support\\Redactor::forConstructorError({$constructorError})]);
            }
        }
        PHP;
    }

    private static function buildCollectingExtraAssignments(string $class, ClassMeta $meta): string
    {
        $body = '';

        foreach ($meta->parameters as $param) {
            if (! $param->viaConstructor) {
                $body .= self::buildCollectingExtraAssignment($class, $param);
            }
        }

        return $body;
    }

    private static function buildCollectingExtraAssignment(string $class, ParameterMeta $param): string
    {
        [$open, $close] = self::propertyWrite($class, $param);
        $error = $param->isSensitive
            ? self::sensitiveError($param, var_export($class, true))
            : '\\StdOut\\SimpleDataObjects\\Support\\Redactor::forConstructorError($e)';

        return "    try {\n"
            ."    {$open}\$x[".var_export($param->phpName, true)."]{$close}"
            ."    } catch (\\Throwable \$e) {\n"
            .'        '.ConfigurationErrors::rethrowCode($param, var_export($class, true))
            .'        $errors['.var_export($param->inputNames[0], true)."] = {$error};\n"
            ."    }\n";
    }

    /** Non-blocking counterpart of buildUnknownKeysCheck(): records '$unknown' instead of throwing. */
    private static function buildCollectingUnknownCheck(string $class, ClassMeta $meta): string
    {
        if (! $meta->rejectUnknownKeys) {
            return '';
        }

        $classExport = var_export($class, true);
        $knownKeys = var_export($meta->knownKeys(), true);

        return "    if (\$u = \\array_diff_key(\$d, {$knownKeys})) {\n"
            ."        \$errors['\$unknown'] = \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::unknownKeys({$classExport}, \\array_keys(\$u))->getMessage();\n"
            ."    }\n";
    }

    /**
     * A failing class-level #[Pipe] becomes a '$pipeline' error and flips
     * $pipelineOk, so callers skip field extraction on an unreliable $d.
     */
    private static function buildCollectingPipelinePrelude(string $class, ClassMeta $meta): string
    {
        if ($meta->pipes === []) {
            return '';
        }

        $classExport = var_export($class, true);

        return "    \$pipelineOk = true;\n"
            ."    try {\n"
            ."        \$d = \\StdOut\\SimpleDataObjects\\Support\\PipelineRunner::run(\$d, {$classExport}, \$pipes);\n"
            ."    } catch (\\Throwable \$e) {\n"
            ."        \\StdOut\\SimpleDataObjects\\Support\\ConfigurationErrors::rethrow(\$e);\n"
            ."        \$errors['\$pipeline'] = \\StdOut\\SimpleDataObjects\\Support\\Redactor::forMessage(\$e->getMessage());\n"
            ."        \$pipelineOk = false;\n"
            ."    }\n";
    }

    /**
     * @return array{0: string, 1: string, 2: string} pipeline block, $pipelineOk-guarded field statements, constructor argument list
     */
    private static function buildCollectingParts(string $class, ClassMeta $meta): array
    {
        $pipelineBlock = self::buildCollectingPipelinePrelude($class, $meta);

        $fieldBody = '';
        $args = [];

        foreach ($meta->parameters as $i => $param) {
            if (! $param->viaConstructor || OutputOnlyParameter::is($param)) {
                continue;
            }

            $target = "\$v{$i}";
            $fieldBody .= self::buildCollectingField($i, $param, $class, $target);
            $args[] = $target;
        }

        $guardedFieldBody = $meta->pipes !== [] ? "    if (\$pipelineOk) {\n{$fieldBody}    }\n" : $fieldBody;

        return [$pipelineBlock, $guardedFieldBody, implode(', ', $args)];
    }

    /** Collecting equivalent of buildPropertyAssignments(): assigns onto $o, recording failures into $errors instead of throwing. */
    private static function buildCollectingPropertyAssignments(string $class, ClassMeta $meta, bool $includePipesPrelude = true, bool $intoArray = false): string
    {
        $pipelineBlock = $includePipesPrelude ? self::buildCollectingPipelinePrelude($class, $meta) : '';
        $hasGate = $includePipesPrelude && $meta->pipes !== [];

        $fieldBody = '';

        foreach ($meta->parameters as $i => $param) {
            if ($param->viaConstructor) {
                continue;
            }

            $deferred = ! $intoArray && (PrivateProperty::setterOwner($class, $param->phpName) !== null || SetHook::exists($class, $param->phpName));
            $target = $intoArray || $deferred ? '$x['.var_export($param->phpName, true).']' : "\$o->{$param->phpName}";
            $field = self::buildCollectingField($i, $param, $class, $target);
            $fieldBody .= $deferred
                ? "    \$x = [];\n{$field}    if (\$x !== []) {\n".self::buildCollectingExtraAssignment($class, $param)."    }\n"
                : $field;
        }

        $guardedFieldBody = $hasGate ? "    if (\$pipelineOk) {\n{$fieldBody}    }\n" : $fieldBody;

        return $pipelineBlock.$guardedFieldBody;
    }

    /**
     * Dispatched by shape: #[Flatten] and nested BaseData/#[DataCollection]
     * fields (unless overridden by #[Cast]) recurse into fromResult() with
     * dot-path errors; everything else reuses fieldAccessExpr() in a try/catch.
     */
    private static function buildCollectingField(int $i, ParameterMeta $param, string $class, string $target): string
    {
        if ($param->flatten) {
            return self::buildCollectingFlattenField($i, $param, $class, $target);
        }

        if ($param->caster === null && $param->dataCollectionClass !== null) {
            return self::buildCollectingCollectionField($i, $param, $class, $target);
        }

        if ($param->caster === null && $param->nestedDataClass !== null) {
            return self::buildCollectingNestedField($i, $param, $class, $target);
        }

        $classExport = var_export($class, true);
        $fieldBody = '';
        $f = self::fieldAccessExpr($i, $param, $classExport, $fieldBody);

        return $fieldBody
            ."    try {\n"
            ."        {$target} = {$f['presence']} ? {$f['present']} : {$f['absent']};\n"
            ."    } catch (\\Throwable \$e) {\n"
            ."        \\StdOut\\SimpleDataObjects\\Support\\ConfigurationErrors::rethrow(\$e);\n"
            ."        \$errors[{$f['missingKey']}] = \$e->getMessage();\n"
            ."    }\n";
    }

    private static function buildCollectingFlattenField(int $i, ParameterMeta $param, string $class, string $target): string
    {
        $classExport = var_export($class, true);
        $nestedClass = "\\{$param->nestedDataClass}";
        $fr = "\$fr{$i}";
        $in = "\$fd{$i}";
        $key = var_export($param->inputNames[0], true);
        $failure = $param->isSensitive
            ? "        \$errors[{$key}] = ".self::sensitiveError($param, $classExport).";\n"
            : "        foreach ({$fr}->errors() as \$ek => \$em) {\n"
                ."            \$errors[\$ek] = \$em;\n"
                ."        }\n";
        $rethrow = ConfigurationErrors::rethrowCode($param, $classExport);
        $hydrate = "    try {\n"
            ."        {$fr} = {$nestedClass}::fromResult({$in});\n"
            ."    } catch (\\Throwable \$e) {\n"
            ."        {$rethrow}"
            ."        throw \$e;\n"
            ."    }\n"
            ."    if ({$fr}->ok()) {\n"
            ."        {$target} = {$fr}->value();\n"
            ."    } else {\n"
            .$failure
            ."    }\n";

        if ($param->pipes === []) {
            $body = "    {$in} = \$d;\n".$hydrate;
        } else {
            $pipeError = $param->isSensitive
                ? self::sensitiveError($param, $classExport)
                : '\\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::invalidValue('.var_export((string) $param->inputNames[0], true).', $e)->getMessage()';
            $body = "    try {\n"
                ."        {$in} = \\StdOut\\SimpleDataObjects\\Support\\PipelineRunner::runOnValue(\$d, ".var_export($param->phpName, true).", \$p[{$i}]->pipes);\n"
                ."    } catch (\\Throwable \$e) {\n"
                ."        {$rethrow}"
                ."        {$in} = \$e;\n"
                ."        \$errors[{$key}] = {$pipeError};\n"
                ."    }\n"
                ."    if (! {$in} instanceof \\Throwable) {\n"
                .$hydrate
                ."    }\n";
        }

        if (! $param->allowsNull && ! $param->hasDefault) {
            return $body;
        }

        return "    if (\\StdOut\\SimpleDataObjects\\Support\\ValueCaster::flattenAbsent(\$p[{$i}], \$d)) {\n"
            ."        {$target} = ".self::flattenAbsentValue($i, $param, $classExport).";\n"
            ."    } else {\n"
            .$body
            ."    }\n";
    }

    private static function buildCollectingNestedField(int $i, ParameterMeta $param, string $class, string $target): string
    {
        $classExport = var_export($class, true);
        $nestedClass = "\\{$param->nestedDataClass}";
        $prefix = var_export((string) $param->inputNames[0], true);

        $fieldBody = '';
        [$key, $presence] = self::resolveKeyExpr($i, $param->inputNames, $fieldBody);
        $missingKey = var_export($param->inputNames[0], true);

        $absent = match (true) {
            $param->isOptional => "{$target} = \\StdOut\\SimpleDataObjects\\Optional::missing();",
            $param->hasDefault => "{$target} = ".self::defaultRead($i, $param, $classExport).';',
            $param->allowsNull => "{$target} = null;",
            default => "\$errors[{$missingKey}] = \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::missingField({$classExport}, {$missingKey})->getMessage();",
        };

        $raw = "\$raw{$i}";
        $fr = "\$fr{$i}";
        $caught = $param->isSensitive ? self::sensitiveError($param, $classExport) : '\\StdOut\\SimpleDataObjects\\Support\\Redactor::forMessage($e->getMessage())';
        $failure = $param->isSensitive
            ? "                    \$errors[{$missingKey}] = {$caught};\n"
            : "                    foreach ({$fr}->errors() as \$ek => \$em) {\n"
                ."                        \$errors[{$prefix}.'.'.\$ek] = \$em;\n"
                ."                    }\n";
        $pipe = self::collectingPipe($i, $param, $raw);
        $keptAsIs = ($param->isOptional ? " || {$raw} instanceof \\StdOut\\SimpleDataObjects\\Optional" : '')
            .($param->unionScalars !== [] ? " || \$p[{$i}]->acceptsAsScalar({$raw})" : '');

        return $fieldBody
            ."    if ({$presence}) {\n"
            ."        try {\n"
            ."            {$raw} = \$d[{$key}];\n"
            .$pipe
            ."            if ({$raw} === null) {\n"
            ."                {$target} = null;\n"
            ."            } elseif ({$raw} instanceof {$nestedClass}{$keptAsIs}) {\n"
            ."                {$target} = {$raw};\n"
            ."            } else {\n"
            ."                {$fr} = {$nestedClass}::fromResult({$raw});\n"
            ."                if ({$fr}->ok()) {\n"
            ."                    {$target} = {$fr}->value();\n"
            ."                } else {\n"
            .$failure
            ."                }\n"
            ."            }\n"
            ."        } catch (\\Throwable \$e) {\n"
            .'            '.ConfigurationErrors::rethrowCode($param, $classExport)
            ."            \$errors[{$missingKey}] = {$caught};\n"
            ."        }\n"
            ."    } else {\n"
            ."        {$absent}\n"
            ."    }\n";
    }

    /** An explicit Optional skips the pipes, as it does in ValueCaster::cast(). */
    private static function collectingPipe(int $i, ParameterMeta $param, string $raw): string
    {
        if ($param->pipes === []) {
            return '';
        }

        $run = "{$raw} = \\StdOut\\SimpleDataObjects\\Support\\PipelineRunner::runOnValue({$raw}, ".var_export($param->phpName, true).", \$p[{$i}]->pipes);";

        return $param->isOptional
            ? "            if (! {$raw} instanceof \\StdOut\\SimpleDataObjects\\Optional) {\n                {$run}\n            }\n"
            : "            {$run}\n";
    }

    private static function buildCollectingCollectionField(int $i, ParameterMeta $param, string $class, string $target): string
    {
        $classExport = var_export($class, true);
        $itemClass = "\\{$param->dataCollectionClass}";
        $prefix = var_export((string) $param->inputNames[0], true);

        $fieldBody = '';
        [$key, $presence] = self::resolveKeyExpr($i, $param->inputNames, $fieldBody);
        $missingKey = var_export($param->inputNames[0], true);

        $absent = match (true) {
            $param->isOptional => "{$target} = \\StdOut\\SimpleDataObjects\\Optional::missing();",
            $param->hasDefault => "{$target} = ".self::defaultRead($i, $param, $classExport).';',
            $param->allowsNull => "{$target} = null;",
            default => "\$errors[{$missingKey}] = \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::missingField({$classExport}, {$missingKey})->getMessage();",
        };

        $raw = "\$raw{$i}";
        $items = "\$items{$i}";
        $ok = "\$itemsOk{$i}";
        $idx = "\$idx{$i}";
        $item = "\$item{$i}";
        $ir = "\$ir{$i}";
        $caught = $param->isSensitive ? self::sensitiveError($param, $classExport) : '\\StdOut\\SimpleDataObjects\\Support\\Redactor::forMessage($e->getMessage())';
        $failure = $param->isSensitive
            ? "                        \$errors[{$missingKey}] = {$caught};\n"
            : "                        foreach ({$ir}->errors() as \$ek => \$em) {\n"
                ."                            \$errors[{$prefix}.'.'.{$idx}.'.'.\$ek] = \$em;\n"
                ."                        }\n";
        $nullBranch = $param->allowsNull ? 'null' : 'new \\StdOut\\SimpleDataObjects\\TypedDataCollection()';
        $pipe = self::collectingPipe($i, $param, $raw);
        $optional = $param->isOptional
            ? "            } elseif ({$raw} instanceof \\StdOut\\SimpleDataObjects\\Optional) {\n"
                ."                {$target} = {$raw};\n"
            : '';

        return $fieldBody
            ."    if ({$presence}) {\n"
            ."        try {\n"
            ."            {$raw} = \$d[{$key}];\n"
            .$pipe
            ."            if ({$raw} === null) {\n"
            ."                {$target} = {$nullBranch};\n"
            .$optional
            ."            } else {\n"
            ."                {$items} = [];\n"
            ."                {$ok} = true;\n"
            ."                if (! \\is_iterable({$raw})) {\n"
            .'                    throw \\StdOut\\SimpleDataObjects\\Exceptions\\DataHydrationException::invalidValue('.var_export((string) $param->inputNames[0], true).", new \\InvalidArgumentException('A data collection expects an array, got '.\\get_debug_type({$raw}).'.'));\n"
            ."                }\n"
            ."                foreach ({$raw} as {$idx} => {$item}) {\n"
            ."                    if ({$item} instanceof {$itemClass}) {\n"
            ."                        {$items}[] = {$item};\n"
            ."                        continue;\n"
            ."                    }\n"
            ."                    {$ir} = {$itemClass}::fromResult({$item});\n"
            ."                    if ({$ir}->ok()) {\n"
            ."                        {$items}[] = {$ir}->value();\n"
            ."                    } else {\n"
            ."                        {$ok} = false;\n"
            .$failure
            ."                    }\n"
            ."                }\n"
            ."                if ({$ok}) {\n"
            ."                    {$target} = new \\StdOut\\SimpleDataObjects\\TypedDataCollection({$items});\n"
            ."                }\n"
            ."            }\n"
            ."        } catch (\\Throwable \$e) {\n"
            .'            '.ConfigurationErrors::rethrowCode($param, $classExport)
            ."            \$errors[{$missingKey}] = {$caught};\n"
            ."        }\n"
            ."    } else {\n"
            ."        {$absent}\n"
            ."    }\n";
    }
}
