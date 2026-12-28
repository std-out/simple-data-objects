<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class FlatNullableOuterData extends BaseData
{
    public function __construct(
        #[Flatten]
        public readonly ?FlatNullableHolderData $holder = null,
        #[Flatten]
        public readonly ?FlatNestedHolderData $team = null,
        #[Flatten]
        public readonly ?PaymentMethodData $payment = null,
        #[DataCollection(FlatNullableHolderData::class)]
        public readonly ?TypedDataCollection $others = null,
    ) {}
}
