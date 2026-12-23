<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class ConstructorHelperData extends BaseData
{
    public function __construct(public readonly string $pan)
    {
        try {
            self::assertAccepted($pan);
        } catch (\DomainException $e) {
            throw new \LogicException('Card check failed.', 0, $e);
        }
    }

    private static function assertAccepted(string $pan): void
    {
        array_map(static fn (string $value): never => throw new \DomainException('Card rejected.'), [$pan]);
    }
}
