<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class StaleRulesParentData extends BaseData
{
    public function __construct(
        public readonly StaleRulesZipData $address,
    ) {}
}
