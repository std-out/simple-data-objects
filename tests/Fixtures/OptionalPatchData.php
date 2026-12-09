<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Optional;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class OptionalPatchData extends BaseData
{
    public function __construct(
        public readonly AddressData|Optional $address,
        public readonly Status|Optional $status,
        #[DataCollection(UserData::class)]
        public readonly TypedDataCollection|Optional $members,
        #[Pipe(ThrowingValuePipe::class)]
        public readonly AddressData|Optional $piped,
        #[DataCollection(UserData::class), Pipe(ThrowingValuePipe::class)]
        public readonly TypedDataCollection|Optional $pipedMembers,
    ) {}
}
