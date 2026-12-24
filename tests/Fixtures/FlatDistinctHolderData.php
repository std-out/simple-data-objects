<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class FlatDistinctHolderData extends BaseData
{
    public function __construct(
        #[Flatten]
        public readonly FlatDistinctData $list,
        #[DataCollection(FlatDistinctHolderData::class)]
        public readonly ?TypedDataCollection $children = null,
        #[DataCollection(FlatSharedKeyData::class)]
        public readonly ?TypedDataCollection $contacts = null,
    ) {}
}
