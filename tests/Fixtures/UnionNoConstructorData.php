<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class UnionNoConstructorData extends BaseData
{
    public int|string $id;
}
