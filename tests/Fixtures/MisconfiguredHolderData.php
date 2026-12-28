<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class MisconfiguredHolderData extends BaseData
{
    public function __construct(
        public readonly string $name,
        public readonly ?VariadicConstructorData $nested = null,
        #[DataCollection(VariadicConstructorData::class)]
        public readonly ?TypedDataCollection $items = null,
        public readonly ?AbstractPlainData $abstract = null,
        #[Pipe(MisconfiguredValuePipe::class)]
        public readonly ?string $piped = null,
    ) {}
}
