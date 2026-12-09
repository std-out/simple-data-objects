<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class ScalarMembersUnionData extends BaseData
{
    public function __construct(
        public readonly UserData|float $amount,
        public readonly UserData|bool $flag,
        public readonly Status|true $on,
        public readonly Status|false $off,
    ) {}
}
