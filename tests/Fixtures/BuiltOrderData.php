<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

#[InferRules]
final class BuiltOrderData extends BaseData
{
    public function __construct(
        public readonly BuiltLineData $main,
        #[DataCollection(BuiltLineData::class)]
        public readonly TypedDataCollection $lines,
    ) {}
}
