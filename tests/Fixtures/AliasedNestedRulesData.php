<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class AliasedNestedRulesData extends BaseData
{
    public function __construct(
        #[MapInputName('payment_method')]
        public readonly PaymentMethodData $paymentMethod,
        #[MapInputName('holder_in')]
        public readonly OptionalLeafHolderData $holder,
        #[MapInputName('holders_in'), DataCollection(OptionalLeafHolderData::class)]
        public readonly TypedDataCollection $holders,
    ) {}
}
