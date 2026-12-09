<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use InvalidArgumentException;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\ProvidesJsonSchema;

final class FloatCast implements CastsValue, ProvidesJsonSchema
{
    public function __construct(
        private readonly int $decimals = -1,
        private readonly bool $finite = true,
    ) {}

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self($state['decimals'], $state['finite'] ?? true);
    }

    public function get(#[\SensitiveParameter] mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (\is_array($value) || \is_object($value)) {
            throw new InvalidArgumentException('FloatCast expects a scalar, got '.get_debug_type($value).'.');
        }

        $float = \is_int($value) || \is_float($value) || (\is_string($value) && is_numeric($value))
            ? (float) $value
            : throw new InvalidArgumentException('FloatCast expects a number or a numeric string, got '.get_debug_type($value).'.');

        if ($this->finite && ! is_finite($float)) {
            throw new InvalidArgumentException('FloatCast rejects INF and NAN; pass finite: false to accept them.');
        }

        return $this->decimals >= 0 ? round($float, $this->decimals) : $float;
    }

    public function set(#[\SensitiveParameter] mixed $value): ?float
    {
        return $this->get($value);
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return ['type' => 'number'];
    }
}
