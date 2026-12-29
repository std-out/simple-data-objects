<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

final class RejectingGuard
{
    public static function check(#[\SensitiveParameter] string $value): string
    {
        return str_starts_with($value, 'tok-') ? throw new \DomainException("Rejected\n'{$value}'.") : $value;
    }
}
