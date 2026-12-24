<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class FlatAliasedOuterData extends BaseData
{
    public function __construct(
        #[Flatten]
        public readonly FlatAliasedHolderData $holder,
        #[DataCollection(FlatAliasedHolderData::class)]
        public readonly ?TypedDataCollection $others = null,
    ) {}
}
