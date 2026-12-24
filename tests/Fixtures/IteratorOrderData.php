<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\Attributes\RejectUnknownKeys;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

#[RejectUnknownKeys]
class IteratorOrderData extends BaseData
{
    public function __construct(
        #[MapInputName('items', 'lines')]
        #[DataCollection(IteratorOrderLineData::class)]
        public readonly TypedDataCollection $items,
        public readonly ?IteratorOrderLineData $main = null,
    ) {}
}
