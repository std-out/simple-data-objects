<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class SensitiveMisconfiguredData extends BaseData
{
    use HasSensitiveFields;

    public function __construct(
        #[Sensitive]
        public readonly ?VariadicConstructorData $nested = null,
        #[Sensitive, DataCollection(VariadicConstructorData::class)]
        public readonly ?TypedDataCollection $items = null,
        #[Sensitive]
        public readonly ?AbstractPlainData $abstract = null,
        #[Sensitive, Pipe(MisconfiguredValuePipe::class)]
        public readonly ?string $piped = null,
        #[Sensitive]
        public readonly ?SensitiveMisconfiguredData $inner = null,
    ) {}
}
