<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class SensitiveNestedData extends BaseData
{
    use HasSensitiveFields;

    public function __construct(
        #[Sensitive]
        public readonly SensitiveStatusData $item,
        #[Sensitive, DataCollection(SensitiveStatusData::class)]
        public readonly TypedDataCollection $items,
        #[Sensitive]
        public readonly ?SensitiveStatusData $nullable = null,
        #[Sensitive, Pipe(ThrowingValuePipe::class)]
        public readonly ?SensitiveStatusData $piped = null,
        #[Sensitive, DataCollection(SensitiveStatusData::class), Pipe(ThrowingValuePipe::class)]
        public readonly ?TypedDataCollection $pipedItems = null,
        #[Sensitive, Pipe(ThrowingValuePipe::class)]
        public readonly ?string $pin = null,
    ) {}
}
