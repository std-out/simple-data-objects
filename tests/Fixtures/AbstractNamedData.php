<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

abstract class AbstractNamedData extends BaseData
{
    public function __construct(public readonly string $name) {}
}
