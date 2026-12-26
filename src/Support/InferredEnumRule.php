<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** @internal */
final class InferredEnumRule
{
    private const string PREFIX = 'sdo-enum:';

    /** @var array<string, Enum> */
    private static array $rules = [];

    /** @param  class-string<\BackedEnum>  $enum */
    public static function reference(string $enum): string
    {
        return self::PREFIX.$enum;
    }

    /**
     * @param  array<string, array<mixed>>  $rules
     * @return array<string, array<mixed>>
     */
    public static function resolve(array $rules): array
    {
        foreach ($rules as $key => $keyRules) {
            foreach ($keyRules as $i => $rule) {
                if (is_string($rule) && str_starts_with($rule, self::PREFIX)) {
                    $rules[$key][$i] = self::$rules[$rule] ??= Rule::enum(substr($rule, strlen(self::PREFIX)));
                }
            }
        }

        return $rules;
    }
}
