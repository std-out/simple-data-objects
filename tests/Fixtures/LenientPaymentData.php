<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\UnknownEnumAsNull;
use StdOut\SimpleDataObjects\BaseData;

#[UnknownEnumAsNull]
final class LenientPaymentData extends BaseData
{
    public ?Status $status;

    public string $reference;
}
