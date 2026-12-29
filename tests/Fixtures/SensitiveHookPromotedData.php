<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

final class SensitiveHookPromotedData extends BaseData
{
    use HasSensitiveFields;

    public function __construct(
        #[Sensitive]
        public string $secret {
            set(#[\SensitiveParameter] string $value) {
                $this->secret = RejectingGuard::check($value);
            }
        },
    ) {}
}
