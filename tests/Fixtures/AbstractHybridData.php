<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

abstract class AbstractHybridData extends BaseData
{
    public ?string $note = null;

    public function __construct(public readonly string $name) {}
}
