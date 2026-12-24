<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Discriminator;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

#[Discriminator(field: 'type', map: ['parcel' => BuiltParcelData::class])]
abstract class BuiltShipmentData extends BaseData
{
    public function __construct(
        public readonly string $type,
        #[DataCollection(BuiltLineData::class)]
        public readonly TypedDataCollection $lines,
    ) {}
}
