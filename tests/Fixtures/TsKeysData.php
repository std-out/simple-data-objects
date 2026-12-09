<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Computed;
use StdOut\SimpleDataObjects\Attributes\IgnoreIfNull;
use StdOut\SimpleDataObjects\Attributes\MapOutputName;
use StdOut\SimpleDataObjects\BaseData;

final class TsKeysData extends BaseData
{
    public function __construct(
        #[MapOutputName('first-name')]
        public readonly string $firstName,
        #[MapOutputName('2fa')]
        public readonly bool $twoFactor,
        #[MapOutputName("it's")]
        public readonly int $quoted,
        #[IgnoreIfNull]
        public readonly ?string $subtitle = null,
        #[IgnoreIfNull]
        public readonly ?AddressData $address = null,
        #[IgnoreIfNull]
        public readonly ?Status $status = null,
    ) {}

    #[Computed('full-name')]
    public function fullName(): string
    {
        return $this->firstName;
    }
}
