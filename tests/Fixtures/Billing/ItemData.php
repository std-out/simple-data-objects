<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures\Billing;

use StdOut\SimpleDataObjects\BaseData;

final class ItemData extends BaseData
{
    public function __construct(public readonly float $price) {}
}
