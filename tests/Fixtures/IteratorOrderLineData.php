<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class IteratorOrderLineData extends BaseData
{
    public function __construct(
        #[Rules(['required', 'string', 'min:2'])]
        public readonly string $sku,
        #[DataCollection(NestedRulesNameData::class)]
        public readonly ?TypedDataCollection $options = null,
    ) {}
}
