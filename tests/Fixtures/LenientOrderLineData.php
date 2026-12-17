<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\UnknownEnumAsNull;
use StdOut\SimpleDataObjects\BaseData;

#[UnknownEnumAsNull]
final class LenientOrderLineData extends BaseData
{
    public function __construct(
        public readonly ?Status $status = null,
    ) {}
}
