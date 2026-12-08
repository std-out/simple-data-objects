<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class StaleRulesZipData extends BaseData
{
    public function __construct(
        #[Rules(['size:5'])]
        public readonly string $zip,
    ) {}
}
