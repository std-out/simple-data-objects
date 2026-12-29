<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class EchoedData extends BaseData
{
    public function __construct(public readonly string $token) {}

    public function reject(): never
    {
        throw new \DomainException("Rejected '{$this->token}'.");
    }
}
