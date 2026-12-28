<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

class PrivateConstructorData extends BaseData
{
    public ?string $note = null;

    private function __construct(public readonly string $name)
    {
        if ($name === '' || strlen($name) > 12) {
            throw new \DomainException('Name rejected.');
        }
    }
}
