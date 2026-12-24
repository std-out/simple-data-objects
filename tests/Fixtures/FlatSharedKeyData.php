<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class FlatSharedKeyData extends BaseData
{
    public function __construct(
        #[Flatten]
        public readonly FlatAliasedData $contact,
        #[Rules(['required', 'ends_with:.com'])]
        public readonly string $e_mail,
        public readonly ?int $years = null,
    ) {}
}
