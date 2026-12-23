<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;

final class StrictInheritedFlattenData extends StrictApiData
{
    public function __construct(
        #[Flatten]
        public readonly AddressData $address,
    ) {}
}
