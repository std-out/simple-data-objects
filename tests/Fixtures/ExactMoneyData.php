<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\MoneyCast;
use StdOut\SimpleDataObjects\ValueObjects\Money;

final class ExactMoneyData extends BaseData
{
    public function __construct(
        #[Cast(new MoneyCast('USD', rounding: null))]
        public readonly Money $price,
        #[Cast(new MoneyCast('USD', rounding: \RoundingMode::HalfEven))]
        public readonly ?Money $tax = null,
    ) {}
}
