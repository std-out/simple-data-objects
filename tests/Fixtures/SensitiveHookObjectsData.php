<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class SensitiveHookObjectsData extends BaseData
{
    use HasSensitiveFields;

    #[Sensitive]
    public ?EchoedData $nested {
        set(#[\SensitiveParameter] ?EchoedData $value) {
            $this->nested = $value?->reject();
        }
    }

    /** @var TypedDataCollection<EchoedData>|null */
    #[Sensitive, DataCollection(EchoedData::class)]
    public ?TypedDataCollection $items {
        set(#[\SensitiveParameter] ?TypedDataCollection $value) {
            $this->items = $value?->first()?->reject();
        }
    }

    #[Sensitive, Flatten]
    public ?EchoedData $flat {
        set(#[\SensitiveParameter] ?EchoedData $value) {
            $this->flat = $value?->reject();
        }
    }
}
