<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class FlatRequiredCodeHolderData extends BaseData
{
    public function __construct(
        #[Rules(['required', 'string'])]
        public readonly string $code,
        #[Flatten]
        public readonly ?FlatOptionalCodeData $details = null,
    ) {}
}
