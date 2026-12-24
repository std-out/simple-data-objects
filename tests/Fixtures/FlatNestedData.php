<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class FlatNestedData extends BaseData
{
    public function __construct(
        #[MapInputName('owner', 'holder')]
        public readonly ?NestedRulesNameData $owner = null,
        public readonly NestedRulesNameData $reviewer = new NestedRulesNameData('Alice'),
        #[MapInputName('people', 'members')]
        #[DataCollection(NestedRulesNameData::class)]
        public readonly ?TypedDataCollection $people = null,
    ) {}
}
