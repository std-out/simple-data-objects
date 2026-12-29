<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

class PrivateSetReadonlyParentData extends BaseData
{
    public private(set) readonly ?string $bio;

    public private(set) readonly ?UserData $owner;

    public protected(set) readonly string $note;

    public function __construct(
        public private(set) readonly string $code,
        public protected(set) readonly int $rank,
    ) {}
}
