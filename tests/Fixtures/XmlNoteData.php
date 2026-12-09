<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\XmlAttribute;
use StdOut\SimpleDataObjects\BaseData;

final class XmlNoteData extends BaseData
{
    public function __construct(
        #[XmlAttribute]
        public readonly string $title,
        public readonly string $body,
        #[XmlAttribute]
        public readonly ?string $lang = null,
        public readonly ?XmlVendorData $vendor = null,
    ) {}
}
