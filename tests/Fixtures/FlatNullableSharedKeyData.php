<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Optional;

final class FlatNullableSharedKeyData extends BaseData
{
    public function __construct(
        #[Flatten]
        public readonly ?FlatAliasedData $contact,
        #[Rules(['sometimes', 'string', 'ends_with:.com'])]
        public readonly string|Optional $email,
        #[Rules(['sometimes', 'required', 'string', 'max:5'])]
        public readonly string|Optional $unit,
    ) {}
}
