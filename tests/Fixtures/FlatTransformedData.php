<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\MapOutputName;
use StdOut\SimpleDataObjects\Attributes\Rules;
use StdOut\SimpleDataObjects\Attributes\TransformKeys;
use StdOut\SimpleDataObjects\BaseData;

#[TransformKeys(TransformKeys::SNAKE_CASE)]
final class FlatTransformedData extends BaseData
{
    public function __construct(
        #[Rules(['required', 'digits:5'])]
        public readonly string $zipCode,
        #[MapOutputName('country')]
        #[Rules(['required', 'size:2'])]
        public readonly string $countryCode,
    ) {}
}
