<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class UncompilableRuleData extends BaseData
{
    public function __construct(
        #[Rules([new UncompilableRule])]
        public readonly string $name,
    ) {}
}
