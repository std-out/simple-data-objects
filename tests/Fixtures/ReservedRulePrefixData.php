<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

#[InferRules]
final class ReservedRulePrefixData extends BaseData
{
    public function __construct(
        #[Rules(['sdo-enum:'.Status::class], merge: true)]
        public readonly Status $status,
        #[Rules(['sdo-enum:=x', 'string'])]
        public readonly string $literal = '',
    ) {}
}
