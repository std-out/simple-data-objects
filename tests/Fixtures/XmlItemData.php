<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\XmlAttribute;
use StdOut\SimpleDataObjects\BaseData;

final class XmlItemData extends BaseData
{
    public function __construct(
        #[XmlAttribute]
        public readonly int $id,
        #[XmlAttribute]
        public readonly bool $active = true,
        public readonly ?float $price = null,
        public readonly ?int $stock = null,
        public readonly ?XmlVendorData $vendor = null,
    ) {}
}
