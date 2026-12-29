<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\BaseData;

final class RejectingHookData extends BaseData
{
    public string $label {
        set {
            $this->label = RejectingGuard::check($value);
        }
    }

    #[Flatten]
    public ?EchoedData $flat {
        set {
            $this->flat = $value?->reject();
        }
    }
}
