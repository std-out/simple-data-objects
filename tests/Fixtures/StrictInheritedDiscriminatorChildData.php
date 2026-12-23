<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

final class StrictInheritedDiscriminatorChildData extends StrictInheritedDiscriminatorData
{
    public function __construct(public readonly string $type) {}
}
