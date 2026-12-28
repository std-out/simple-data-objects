<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class VirtualNestedData extends BaseData
{
    public ValidatedUserData $copy {
        get => $this->user;
    }

    public ValidatedUserData $user;
}
