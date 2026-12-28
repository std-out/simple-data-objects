<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class SameNameItemsData extends BaseData
{
    public function __construct(
        public readonly Billing\ItemData $billed,
        #[DataCollection(Shipping\ItemData::class)]
        public readonly TypedDataCollection $shipped,
        public readonly UserData $owner,
    ) {}
}
