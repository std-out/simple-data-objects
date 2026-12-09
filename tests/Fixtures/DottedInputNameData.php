<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\InferRules;
use StdOut\SimpleDataObjects\Attributes\MapInputName;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

#[InferRules]
final class DottedInputNameData extends BaseData
{
    public function __construct(
        #[MapInputName('contact.email'), Rules(['email'])]
        public readonly string $email,
        #[MapInputName('team.members'), DataCollection(ValidatedUserData::class)]
        public readonly ?TypedDataCollection $members = null,
    ) {}
}
