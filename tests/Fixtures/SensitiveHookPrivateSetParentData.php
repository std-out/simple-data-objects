<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

class SensitiveHookPrivateSetParentData extends BaseData
{
    use HasSensitiveFields;

    #[Sensitive]
    public private(set) string $secret {
        set(#[\SensitiveParameter] string $value) {
            $this->secret = RejectingGuard::check($value);
        }
    }
}
