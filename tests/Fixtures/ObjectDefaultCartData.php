<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class ObjectDefaultCartData extends BaseData
{
    public function __construct(
        public readonly string $id,
        public readonly \ArrayObject $items = new \ArrayObject,
        public readonly array $groups = [new \ArrayObject],
        public readonly AddressData $address = new AddressData('Main St', 'Kyiv'),
        #[DataCollection(AddressData::class)]
        public readonly TypedDataCollection $addresses = new TypedDataCollection,
        public readonly Status $status = Status::Active,
    ) {}
}
