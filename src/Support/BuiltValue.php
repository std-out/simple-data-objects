<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use ArrayAccess;

/**
 * @internal
 *
 * @implements ArrayAccess<mixed, mixed>
 */
final class BuiltValue implements ArrayAccess
{
    public function offsetExists(mixed $offset): bool
    {
        return true;
    }

    public function &offsetGet(mixed $offset): mixed
    {
        $value = null;

        return $value;
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}
}
