<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\BaseData;

final class InputTypeCastData extends BaseData
{
    public function __construct(
        #[Cast(new InputTypeCast)]
        public readonly NestedRulesNameData $name,
    ) {}
}
