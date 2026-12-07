<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class SensitiveStatusData extends BaseData
{
    public function __construct(
        public readonly Status $status,
    ) {}
}
