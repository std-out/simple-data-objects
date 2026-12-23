<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\MapPropertyName;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

class HybridSensitivePinData extends BaseData
{
    use HasSensitiveFields;

    #[MapPropertyName('card_pin')]
    #[Sensitive]
    public string $pin {
        set {
            if (strlen($value) !== 4) {
                throw new \DomainException("Rejected pin {$value}");
            }

            $this->pin = $value;
        }
    }

    public function __construct(public readonly string $name) {}
}
