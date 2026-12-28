<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\BaseData;

final class VirtualOnlyExtraData extends BaseData
{
    #[Flatten]
    public AddressData $address {
        get => new AddressData($this->street, 'Kyiv');
    }

    public function __construct(private readonly string $street) {}
}
