<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use Closure;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;

/**
 * Compiles a specialized toArray() closure per data class. Hidden parameters
 * are dropped at build time; ignoreIfNull / flatten / casters become inline
 * statements; complex values delegate to ValueNormalizer. The closure is
 * scope-bound to the data class so non-public promoted properties remain
 * readable, mirroring the interpreted get_object_vars() behavior.
 *
 * Same code-generation invariants as HydratorCompiler: identifiers come from
 * reflection, free-form strings are embedded via var_export().
 */
final class SerializerCompiler
{
    /**
     * @internal Read directly by BaseData::toArray() for speed — do not mutate.
     *
     * @var array<class-string, Closure(object): array<string, mixed>>
     */
    public static array $serializers = [];

    /**
     * Non-default contexts only, compiled lazily and kept out of $serializers
     * so the no-context path (the only one most classes ever use) never pays
     * for a second array dimension.
     *
     * @internal Read directly by BaseData::toArray() for speed — do not mutate.
     *
     * @var array<class-string, array<string, Closure(object, string): array<string, mixed>>>
     */
    public static array $contextualSerializers = [];

    private const int MAX_CACHED_CONTEXTS = 64;

    /** @var array<class-string, Closure(object, string): array<string, mixed>> */
    private static array $undeclaredContextSerializers = [];

    /** @var array<class-string, array<string, Closure(object, ?string): array<string, mixed>>> */
    private static array $comparableSerializers = [];

    /** @param class-string $class */
    public static function compile(string $class, ?string $context = null): Closure
    {
        // get() may already have restored a persisted closure from the file cache
        $meta = MetadataRegistry::get($class);

        if ($context === null) {
            if (isset(self::$serializers[$class])) {
                return self::$serializers[$class];
            }

            $p = $meta->parameters;

            /** @var Closure(object): array<string, mixed> $fn */
            $fn = Closure::bind(eval('declare(strict_types=1); return '.self::generate($class, $meta).';'), null, $class);

            return self::$serializers[$class] = $fn;
        }

        $p = $meta->parameters;
        $declared = self::declaresContext($meta, $context);

        /** @var Closure(object, string): array<string, mixed> $fn */
        $fn = $declared
            ? Closure::bind(eval('declare(strict_types=1); return '.self::generate($class, $meta, $context, true).';'), null, $class)
            : self::$undeclaredContextSerializers[$class] ??= Closure::bind(eval('declare(strict_types=1); return '.self::generate($class, $meta, null, true).';'), null, $class);

        if ($declared || count(self::$contextualSerializers[$class] ?? []) < self::MAX_CACHED_CONTEXTS) {
            self::$contextualSerializers[$class][$context] = $fn;
        }

        return $fn;
    }

    /**
     * @internal
     *
     * @return array<string, mixed>
     */
    public static function comparable(BaseData $data, ?string $context = null): array
    {
        $class = $data::class;
        $meta = MetadataRegistry::get($class);
        $declared = $context !== null && self::declaresContext($meta, $context) ? $context : null;

        return (self::$comparableSerializers[$class][var_export($declared, true)] ??= self::compileComparable($class, $meta, $declared))($data, $context);
    }

    /**
     * @param  class-string  $class
     * @return Closure(object, ?string): array<string, mixed>
     */
    private static function compileComparable(string $class, ClassMeta $meta, ?string $context): Closure
    {
        $p = $meta->parameters;

        /** @var Closure(object, ?string): array<string, mixed> */
        return Closure::bind(eval('declare(strict_types=1); return '.self::generate($class, $meta, $context, true, true).';'), null, $class);
    }

    public static function flush(): void
    {
        self::$serializers = [];
        self::$contextualSerializers = [];
        self::$undeclaredContextSerializers = [];
        self::$comparableSerializers = [];
    }

    private static function declaresContext(ClassMeta $meta, string $context): bool
    {
        foreach ($meta->parameters as $param) {
            if (in_array($context, $param->hiddenExcept, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the closure source expression. Expects `$p` (parameter list)
     * in the evaluating scope. The caller must Closure::bind() the result to
     * the data class so non-public promoted properties stay readable.
     *
     * @internal also used by MetadataRegistry to persist compiled code
     */
    public static function generate(string $class, ClassMeta $meta, ?string $context = null, bool $contextual = false, bool $comparable = false): string
    {
        $contextExport = $contextual ? '$context' : var_export($context, true);
        $signature = match (true) {
            $comparable => "\\{$class} \$o, ?string \$context",
            $contextual => "\\{$class} \$o, string \$context",
            default => "\\{$class} \$o",
        };
        $normalize = '\\StdOut\\SimpleDataObjects\\Support\\ValueNormalizer::'.($comparable ? 'normalizeComparable' : 'normalize');
        $flattened = $comparable
            ? "\\StdOut\\SimpleDataObjects\\Support\\SerializerCompiler::comparable(\$v, {$contextExport})"
            : "\$v->toArray({$contextExport})";
        $body = '';

        foreach ($meta->parameters as $i => $param) {
            if ($param->isHidden && ! in_array($context, $param->hiddenExcept, true)) {
                continue;
            }

            $key = var_export($param->outputName, true);
            $holdsScalar = PrivateProperty::holdsScalar($class, $param->phpName);

            if ($holdsScalar && $param->caster === null && ! $param->ignoreIfNull) {
                $body .= "    \$r[{$key}] = ".PrivateProperty::readExpression($class, $param->phpName).";\n";

                continue;
            }

            $body .= '    $v = '.PrivateProperty::readExpression($class, $param->phpName).";\n";

            $assign = match (true) {
                // A null flattened value has no key of its own to write.
                $param->flatten => "if (\$v !== null) {\n"
                    ."        \$r = \\array_merge(\$r, {$flattened});\n"
                    .'    }',
                $comparable && $param->caster instanceof EncryptedCast => "\$r[{$key}] = \$v === null ? null : (string) \$v;",
                $param->caster !== null => "\$r[{$key}] = \$p[{$i}]->caster->set(\$v);",
                $holdsScalar => "\$r[{$key}] = \$v;",
                $param->isPlain => "\$r[{$key}] = \$v === null || \\is_scalar(\$v) ? \$v : {$normalize}(\$v, {$contextExport});",
                default => "\$r[{$key}] = {$normalize}(\$v, {$contextExport});",
            };

            $body .= match (true) {
                $param->isOptional && $param->ignoreIfNull => "    if (\$v !== null && ! (\$v instanceof \\StdOut\\SimpleDataObjects\\Optional)) {\n        {$assign}\n    }\n",
                $param->isOptional => "    if (! (\$v instanceof \\StdOut\\SimpleDataObjects\\Optional)) {\n        {$assign}\n    }\n",
                $param->ignoreIfNull => "    if (\$v !== null) {\n        {$assign}\n    }\n",
                default => "    {$assign}\n",
            };
        }

        foreach ($meta->computed as $method => $key) {
            $keyExport = var_export($key, true);
            $body .= "    \$r[{$keyExport}] = {$normalize}(\$o->{$method}(), {$contextExport});\n";
        }

        return <<<PHP
        static function ({$signature}) use (\$p): array {
            \$r = [];
        {$body}    return \$r;
        }
        PHP;
    }
}
