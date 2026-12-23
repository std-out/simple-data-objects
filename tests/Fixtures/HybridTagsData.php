<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\MapPropertyName;
use StdOut\SimpleDataObjects\BaseData;

class HybridTagsData extends BaseData
{
    /** @var array<mixed> */
    #[MapPropertyName('labels')]
    public array $tags;

    /** @var array<mixed> */
    public array $notes = [];

    public function __construct(public readonly string $name) {}
}
