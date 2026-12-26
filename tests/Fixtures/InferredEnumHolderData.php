<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\BaseData;

#[InferRules]
class InferredEnumHolderData extends BaseData
{
    public function __construct(
        public readonly InferredEnumData $order,
    ) {}
}
