<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;

final class VariadicItemsData extends BaseData
{
    /** @var list<UserData> */
    protected readonly array $users;

    public function __construct(
        #[Rules(['required'])]
        public readonly string $name,
        UserData ...$users,
    ) {
        $this->users = array_values($users);
    }
}
