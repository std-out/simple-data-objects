<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use BackedEnum;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Support\ScalarCoercion;
use UnitEnum;

final class EnumCast implements CastsValue
{
    public function __construct(
        private readonly string $enumClass,
        private readonly ?UnitEnum $default = null,
    ) {}

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self($state['enumClass'], $state['default']);
    }

    public function get(#[\SensitiveParameter] mixed $value): ?UnitEnum
    {
        if ($value === null) {
            return $this->default;
        }

        if ($value instanceof $this->enumClass) {
            return $value;
        }

        if (is_subclass_of($this->enumClass, BackedEnum::class)) {
            return ScalarCoercion::toBackedCase($this->enumClass, $value) ?? $this->default;
        }

        // set() writes a pure enum's case name, so get() reads it back by name.
        foreach ($this->enumClass::cases() as $case) {
            if ($case->name === $value) {
                return $case;
            }
        }

        return $this->default;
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
