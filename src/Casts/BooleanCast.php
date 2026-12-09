<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use InvalidArgumentException;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\ProvidesJsonSchema;
use StdOut\SimpleDataObjects\Support\ScalarString;

final class BooleanCast implements CastsValue, ProvidesJsonSchema
{
    private const array TRUTHY = ['true', '1', 'yes', 'on'];

    private const array FALSY = ['false', '0', 'no', 'off', ''];

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self;
    }

    public function get(#[\SensitiveParameter] mixed $value): ?bool
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        $word = strtolower(\is_string($value) ? $value : ScalarString::of($value, 'BooleanCast'));

        return match (true) {
            in_array($word, self::TRUTHY, true) => true,
            in_array($word, self::FALSY, true) => false,
            default => throw new InvalidArgumentException('BooleanCast accepts true, 1, yes, on, false, 0, no, off or an empty string.'),
        };
    }

    public function set(#[\SensitiveParameter] mixed $value): ?bool
    {
        return $value === null ? null : (bool) $value;
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return ['type' => 'boolean'];
    }
}
