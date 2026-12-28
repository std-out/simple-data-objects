<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

class ProtectedConstructorData extends BaseData
{
    use HasSensitiveFields;

    protected function __construct(
        public readonly string $name,
        #[Sensitive]
        public readonly string $pan = '',
    ) {
        if ($name === '') {
            throw new \DomainException('Name rejected.');
        }
    }

    public static function named(string $name): static
    {
        return static::from(['name' => $name]);
    }
}
