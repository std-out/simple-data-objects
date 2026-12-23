<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;
use StdOut\SimpleDataObjects\Concerns\WireableData;

final class WireableSensitiveData extends BaseData implements FakeLivewireWireable
{
    use HasSensitiveFields;
    use WireableData;

    public function __construct(
        public readonly string $holder,
        #[Sensitive]
        public readonly string $pan,
    ) {}
}
