<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\Attributes\Pipe;
use StdOut\SimpleDataObjects\Attributes\RejectUnknownKeys;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Pipes\TrimStringsPipe;

#[InferRules]
#[Pipe(TrimStringsPipe::class)]
#[RejectUnknownKeys]
final class VariadicInputOnlyData extends BaseData
{
    public ?string $note = null;

    private readonly string $joined;

    public function __construct(public readonly string $name, mixed ...$tags)
    {
        $this->joined = implode(',', $tags);
    }

    public function joined(): string
    {
        return $this->joined;
    }
}
