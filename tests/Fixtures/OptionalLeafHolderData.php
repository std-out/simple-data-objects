<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class OptionalLeafHolderData extends BaseData
{
    public function __construct(
        public readonly ?NestedRulesNameData $leaf = null,
    ) {}
}
