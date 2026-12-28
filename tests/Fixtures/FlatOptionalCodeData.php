<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Optional;

final class FlatOptionalCodeData extends BaseData
{
    public function __construct(
        #[Rules(['sometimes', 'string', 'size:3'])]
        public readonly string|Optional $code,
        public readonly ?string $label = null,
    ) {}
}
