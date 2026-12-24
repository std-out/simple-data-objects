<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class LedgerEntryData extends BaseData
{
    public function __construct(
        public readonly string $reference,
        public readonly ?int $sequence = null,
        public readonly ?float $amount = null,
        public readonly ?LedgerEntryData $parent = null,
    ) {}
}
