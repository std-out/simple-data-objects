<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\BaseData;

#[Pipe(MisconfiguredPipe::class)]
final class MisconfiguredPipedData extends BaseData
{
    public function __construct(public readonly string $name) {}
}
