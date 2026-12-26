<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;

class EncryptedOverrideData extends BaseData
{
    public function __construct(
        public readonly string $name,
        #[Cast(new EncryptedCast(provider: StaticKeyProvider::class))]
        public readonly string $token,
    ) {}

    public function toArray(?string $context = null): array
    {
        return ['name' => parent::toArray($context)['name']];
    }
}
