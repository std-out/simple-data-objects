<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class FlatAliasedData extends BaseData
{
    public function __construct(
        #[MapInputName('email', 'e_mail', 'contact.mail')]
        #[Rules(['required', 'email:rfc'])]
        public readonly string $email,
        #[MapInputName('years', 'age')]
        #[Rules(['integer'])]
        public readonly ?int $years = null,
        #[Rules(['required_with:years'])]
        public readonly ?string $unit = null,
    ) {}
}
