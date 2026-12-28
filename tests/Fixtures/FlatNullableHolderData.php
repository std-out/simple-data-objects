<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class FlatNullableHolderData extends BaseData
{
    public function __construct(
        #[Rules(['required', 'min:2'])]
        public readonly string $name,
        #[Flatten]
        public readonly ?FlatAliasedData $contact,
    ) {}
}
