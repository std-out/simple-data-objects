<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class DottedCollectionData extends BaseData
{
    public function __construct(
        #[MapInputName('order.lines')]
        #[DataCollection(BuiltLineData::class)]
        public readonly TypedDataCollection $lines,
        #[MapInputName('order.items')]
        #[DataCollection(DistinctItemData::class)]
        public readonly TypedDataCollection $items,
    ) {}
}
