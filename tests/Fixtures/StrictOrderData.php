<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class StrictOrderData extends BaseData
{
    public function __construct(
        public readonly ?Status $status = null,
        public readonly Status $state = Status::Active,
        public readonly ?LenientOrderLineData $line = null,
        #[DataCollection(LenientOrderLineData::class)]
        public readonly ?TypedDataCollection $lines = null,
    ) {}
}
