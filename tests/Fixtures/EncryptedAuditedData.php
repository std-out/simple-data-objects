<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Attributes\Computed;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;

final class EncryptedAuditedData extends BaseData
{
    /** @var list<string> */
    public static array $audited = [];

    public function __construct(
        #[Cast(new EncryptedCast('TU/pBcXXXWPceeZh0Zt76EgWHOl78yIlUaMoRPQZeME='))]
        public readonly string $token,
    ) {}

    #[Computed]
    public function audit(): string
    {
        self::$audited[] = new SecretData('audited-secret')->toArray()['token'];

        return 'audited';
    }
}
