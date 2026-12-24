<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class BuiltBatchData extends BaseData
{
    public function __construct(
        #[DataCollection(BuiltOrderData::class)]
        public readonly TypedDataCollection $orders,
    ) {}
}
