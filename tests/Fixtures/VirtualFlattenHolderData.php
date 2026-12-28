<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\BaseData;

final class VirtualFlattenHolderData extends BaseData
{
    public function __construct(
        public readonly string $city,
        #[Flatten]
        public readonly ?VirtualOnlyExtraData $detail = null,
    ) {}
}
