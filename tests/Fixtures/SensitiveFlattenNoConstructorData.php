<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

final class SensitiveFlattenNoConstructorData extends BaseData
{
    use HasSensitiveFields;

    #[Sensitive, Flatten]
    public readonly SensitiveStatusData $status;
}
