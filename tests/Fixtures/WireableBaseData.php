<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

abstract class WireableBaseData extends BaseData implements FakeLivewireWireable
{
    use ComposedWireable;
}
