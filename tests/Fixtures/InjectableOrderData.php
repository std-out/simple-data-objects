<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasLaravelIntegration;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

class InjectableOrderData extends BaseData
{
    use HasLaravelIntegration, HasSensitiveFields;

    public function __construct(
        public readonly int $id,
        public readonly Status $status,
        #[Sensitive]
        public readonly ?int $pin = null,
        public readonly ?UserData $owner = null,
        public readonly ?VariadicConstructorData $misconfigured = null,
    ) {}
}
