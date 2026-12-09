<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\CommaSeparatedCast;
use StdOut\SimpleDataObjects\Casts\JsonCast;

#[InferRules]
final class InferredCastData extends BaseData
{
    public function __construct(
        #[Cast(new CommaSeparatedCast)]
        public readonly array $tags,
        #[Cast(new JsonCast)]
        public readonly ?array $meta,
        public readonly UserData|int $owner,
        public readonly Status|string $status,
    ) {}
}
