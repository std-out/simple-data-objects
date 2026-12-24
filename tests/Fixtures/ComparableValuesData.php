<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class ComparableValuesData extends BaseData
{
    public function __construct(
        public readonly mixed $value,
        public readonly ?ComparableValuesData $nested = null,
    ) {}
}
