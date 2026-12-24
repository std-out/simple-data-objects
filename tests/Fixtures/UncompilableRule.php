<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

final class UncompilableRule
{
    public function __toString(): string
    {
        throw new \RuntimeException('rule cannot be compiled');
    }
}
