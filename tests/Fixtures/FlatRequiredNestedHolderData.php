<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\BaseData;

final class FlatRequiredNestedHolderData extends BaseData
{
    public function __construct(
        #[Flatten]
        public readonly FlatRequiredNestedData $team,
    ) {}
}
