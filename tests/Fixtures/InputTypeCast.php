<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Contracts\CastsValue;

final class InputTypeCast implements CastsValue
{
    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self;
    }

    public function get(mixed $value): NestedRulesNameData
    {
        return new NestedRulesNameData(get_debug_type($value));
    }

    public function set(mixed $value): string
    {
        return $value->name;
    }
}
