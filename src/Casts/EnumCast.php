<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use BackedEnum;
use InvalidArgumentException;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Support\Redactor;
use StdOut\SimpleDataObjects\Support\ScalarCoercion;
use UnitEnum;

final class EnumCast implements CastsValue
{
    private bool $required = false;

    public function __construct(
        private readonly string $enumClass,
        private readonly ?UnitEnum $default = null,
    ) {}

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        $cast = new self($state['enumClass'], $state['default']);

        return $state['required'] ?? false ? $cast->required() : $cast;
    }

    /** @internal */
    public function required(): self
    {
        $cast = new self($this->enumClass, $this->default);
        $cast->required = true;

        return $cast;
    }

    public function get(#[\SensitiveParameter] mixed $value): ?UnitEnum
    {
        if ($value === null) {
            return $this->fallback($value);
        }

        if ($value instanceof $this->enumClass) {
            return $value;
        }

        if (is_subclass_of($this->enumClass, BackedEnum::class)) {
            return ScalarCoercion::toBackedCase($this->enumClass, $value) ?? $this->fallback($value);
        }

        // set() writes a pure enum's case name, so get() reads it back by name.
        foreach ($this->enumClass::cases() as $case) {
            if ($case->name === $value) {
                return $case;
            }
        }

        return $this->fallback($value);
    }

    private function fallback(#[\SensitiveParameter] mixed $value): ?UnitEnum
    {
        if ($this->default !== null || ! $this->required) {
            return $this->default;
        }

        $given = is_scalar($value) ? "'".Redactor::forValue((string) $value)."'" : get_debug_type($value);

        throw new InvalidArgumentException("EnumCast expects a case of {$this->enumClass}, got {$given}.");
    }

    public function set(#[\SensitiveParameter] mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        return $value;
    }
}
