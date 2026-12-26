<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use StdOut\SimpleDataObjects\Casts\EncryptedCast;
use StdOut\SimpleDataObjects\Contracts\CastsValue;

/** @internal */
final class MetadataExporter
{
    public static function export(ClassMeta $meta): string
    {
        if (! array_any($meta->parameters, static fn (ParameterMeta $param): bool => $param->caster instanceof EncryptedCast)) {
            return var_export($meta, true);
        }

        $parameters = implode(",\n", array_map(self::parameter(...), $meta->parameters));

        return self::state(ClassMeta::class, 'parameters', "[\n{$parameters},\n]", get_object_vars($meta));
    }

    public static function canExport(CastsValue $caster): bool
    {
        return $caster instanceof EncryptedCast
            ? $caster->referenceSource() !== null
            : method_exists($caster, '__set_state');
    }

    private static function parameter(ParameterMeta $param): string
    {
        return $param->caster instanceof EncryptedCast
            ? self::state(ParameterMeta::class, 'caster', (string) $param->caster->referenceSource(), get_object_vars($param))
            : var_export($param, true);
    }

    /** @param  array<string, mixed>  $state */
    private static function state(string $class, string $property, string $source, array $state): string
    {
        unset($state[$property]);

        return "\\{$class}::__set_state(['{$property}' => {$source}] + ".var_export($state, true).')';
    }
}
