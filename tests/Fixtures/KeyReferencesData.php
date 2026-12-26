<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;

class KeyReferencesData extends BaseData
{
    public function __construct(
        public readonly string $name,
        #[Cast(new EncryptedCast(env: 'SDO_TEST_ENCRYPTION_KEY'))]
        public readonly string $env,
        #[Cast(new EncryptedCast(provider: StaticKeyProvider::class))]
        public readonly string $provider,
        #[Cast(new EncryptedCast(keyring: ConfigurableKeyring::class))]
        public readonly string $keyring,
        #[Cast(new EncryptedCast(keyring: ConfigurableKeyring::class, context: "it's a note"))]
        public readonly ?string $note = null,
    ) {}
}
