<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class BuiltLineData extends BaseData
{
    public function __construct(
        #[Rules(['required', 'string', 'min:2'])]
        public string $sku,
        #[DataCollection(DistinctItemData::class)]
        public ?TypedDataCollection $options = null,
    ) {}
}
