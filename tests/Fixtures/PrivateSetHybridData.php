<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class PrivateSetHybridData extends BaseData
{
    public private(set) string $bio = '';

    public readonly string $slug;

    public function __construct(public readonly string $name) {}
}
