<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class FlatDistinctData extends BaseData
{
    public function __construct(
        #[MapInputName('items', 'rows')]
        #[DataCollection(DistinctItemData::class)]
        public readonly TypedDataCollection $items,
    ) {}
}
