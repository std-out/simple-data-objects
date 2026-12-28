<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Attributes\UnknownEnumAsNull;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\EnumCast;

#[UnknownEnumAsNull]
final class RequiredEnumCastData extends BaseData
{
    public function __construct(
        #[Cast(new EnumCast(Status::class))]
        public readonly Status $status,
        #[Cast(new EnumCast(Status::class))]
        public readonly ?Status $nullable = null,
        #[Cast(new EnumCast(Status::class, Status::Inactive))]
        public readonly Status $defaulted = Status::Active,
    ) {}
}
