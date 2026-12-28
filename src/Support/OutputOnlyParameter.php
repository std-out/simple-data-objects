<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

/** @internal */
final class OutputOnlyParameter
{
    public const string SOURCE = '#none';

    /** @return array<string, mixed> */
    public static function state(string $outputName): array
    {
        return [
            'inputNames' => [$outputName],
            'nestedRules' => [],
            'pipes' => [],
            'viaConstructor' => true,
            'whenLoadedRelation' => null,
            'xmlSource' => self::SOURCE,
        ];
    }

    public static function is(ParameterMeta $param): bool
    {
        return $param->xmlSource === self::SOURCE;
    }
}
