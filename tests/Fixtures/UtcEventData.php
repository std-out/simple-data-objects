<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use DateTimeImmutable;
use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\DateTimeImmutableCast;

final class UtcEventData extends BaseData
{
    public function __construct(
        #[Cast(new DateTimeImmutableCast('Y-m-d H:i:s', timezone: 'UTC'))]
        public readonly DateTimeImmutable $at,
    ) {}
}
