<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class NullableSchemaData extends BaseData
{
    public function __construct(
        public readonly ?AddressData $address,
        public readonly ?Status $status,
        #[Rules(['in:1,2,3'])]
        public readonly int $level,
        #[Rules(['in:0.5,1.5'])]
        public readonly ?float $ratio,
    ) {}
}
