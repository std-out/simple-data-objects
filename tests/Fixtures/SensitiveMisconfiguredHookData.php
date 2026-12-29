<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

final class SensitiveMisconfiguredHookData extends BaseData
{
    use HasSensitiveFields;

    #[Sensitive]
    public string $secret {
        set(#[\SensitiveParameter] string $value) {
            $this->secret = VariadicConstructorData::from(['tags' => $value])->toJson();
        }
    }
}
