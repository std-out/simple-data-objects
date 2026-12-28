<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\Attributes\MapOutputName;
use StdOut\SimpleDataObjects\Attributes\RejectUnknownKeys;
use StdOut\SimpleDataObjects\BaseData;

#[InferRules, RejectUnknownKeys]
final class VirtualPropertyData extends BaseData
{
    #[MapOutputName('full_name')]
    public string $fullName {
        get => "{$this->first} {$this->last}";
    }

    public UserData $contact {
        get => new UserData($this->fullName, 'team@example.com');
    }

    public ?string $note = null;

    public function __construct(
        public readonly string $first,
        public readonly string $last,
    ) {}
}
