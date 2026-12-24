<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class UnstoredParameterData extends BaseData
{
    public readonly string $slug;

    public function __construct(string $title)
    {
        $this->slug = strtolower($title);
    }
}
