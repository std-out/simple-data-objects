<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\MapOutputName;
use StdOut\SimpleDataObjects\BaseData;

final class OutputNameCollisionData extends BaseData
{
    public function __construct(
        #[MapOutputName('b')]
        public readonly string $a,
        public readonly string $b,
    ) {}
}
