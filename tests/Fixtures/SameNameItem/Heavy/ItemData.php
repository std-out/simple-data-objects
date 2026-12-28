<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures\SameNameItem\Heavy;

use StdOut\SimpleDataObjects\Tests\Fixtures\SameNameItemData;

final class ItemData extends SameNameItemData
{
    public function __construct(public readonly string $kind) {}
}
