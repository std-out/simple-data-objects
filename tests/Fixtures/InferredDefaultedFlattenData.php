<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\BaseData;

#[InferRules]
final class InferredDefaultedFlattenData extends BaseData
{
    public function __construct(
        public readonly string $name,
        #[Flatten]
        public readonly InferredZipAddressData $address = new InferredZipAddressData('Main', '01001'),
    ) {}
}
