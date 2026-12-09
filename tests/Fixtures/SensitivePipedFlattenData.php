<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;

final class SensitivePipedFlattenData extends BaseData
{
    use HasSensitiveFields;

    public function __construct(
        #[Sensitive, Flatten, Pipe(ThrowingValuePipe::class)]
        public readonly SensitiveStatusData $status,
    ) {}
}
