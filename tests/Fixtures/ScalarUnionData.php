<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class ScalarUnionData extends BaseData
{
    public function __construct(
        public readonly UserData|int $owner,
        public readonly AddressData|string|null $address = null,
    ) {}
}
