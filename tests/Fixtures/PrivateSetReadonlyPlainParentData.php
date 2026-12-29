<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

class PrivateSetReadonlyPlainParentData extends BaseData
{
    public private(set) readonly string $code;

    public protected(set) readonly int $rank;

    public private(set) readonly ?string $bio;

    public private(set) readonly ?UserData $owner;

    public protected(set) readonly string $note;
}
