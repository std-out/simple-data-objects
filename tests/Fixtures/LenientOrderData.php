<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Casts\EnumCast;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class LenientOrderData extends LenientApiData
{
    public function __construct(
        public readonly ?Status $status = null,
        public readonly Status $state = Status::Active,
        public readonly ?Priority $priority = null,
        #[Cast(new EnumCast(Status::class, Status::Inactive))]
        public readonly ?Status $castStatus = null,
        public readonly ?StrictOrderLineData $line = null,
        #[DataCollection(StrictOrderLineData::class)]
        public readonly ?TypedDataCollection $lines = null,
        public readonly Status|string|null $label = null,
    ) {}
}
