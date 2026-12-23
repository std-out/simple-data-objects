<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

final class WireableSensitiveChildData extends WireableBaseData
{
    use HasSensitiveFields;

    #[Sensitive]
    public string $token;
}
