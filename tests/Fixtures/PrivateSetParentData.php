<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Hidden;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

class PrivateSetParentData extends BaseData
{
    use HasSensitiveFields;

    #[Rules(['nullable', 'min:2'])]
    public private(set) ?string $bio = null;

    public private(set) ?UserData $owner = null;

    public protected(set) ?string $note = null;

    #[Hidden, Sensitive]
    public private(set) ?string $pin = null {
        set {
            if ($value === 'bad-pin') {
                throw new \InvalidArgumentException("rejected {$value}");
            }

            $this->pin = $value;
        }
    }

    public readonly string $slug;

    public function __construct(public readonly string $name) {}
}
