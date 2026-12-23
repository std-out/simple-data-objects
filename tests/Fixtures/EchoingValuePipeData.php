<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class EchoingValuePipeData extends BaseData
{
    /** @param  TypedDataCollection<AddressData>|null  $addresses */
    public function __construct(
        #[Pipe(EchoingValuePipe::class)]
        public readonly ?string $name = null,
        #[Pipe(EchoingValuePipe::class)]
        public readonly ?AddressData $address = null,
        #[DataCollection(AddressData::class)]
        #[Pipe(EchoingValuePipe::class)]
        public readonly ?TypedDataCollection $addresses = null,
    ) {}
}
