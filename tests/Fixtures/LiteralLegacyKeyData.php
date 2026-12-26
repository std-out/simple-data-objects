<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;

class LiteralLegacyKeyData extends BaseData
{
    public function __construct(
        #[Cast(new EncryptedCast('diwI/BehzF8A0kj4tQ8vL00X/yk0rDHmTerLP1uz8uw=', keyring: TestKeyring::class))]
        public readonly string $token,
    ) {}
}
