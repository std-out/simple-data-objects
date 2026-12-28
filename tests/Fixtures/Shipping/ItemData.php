<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures\Shipping;

use StdOut\SimpleDataObjects\BaseData;

final class ItemData extends BaseData
{
    public function __construct(public readonly int $weight) {}
}
