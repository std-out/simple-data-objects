<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class SensitiveHookHolderData extends BaseData
{
    /** @param TypedDataCollection<SensitiveHookData>|null $items */
    public function __construct(
        public readonly ?SensitiveHookData $nested = null,
        #[DataCollection(SensitiveHookData::class)]
        public readonly ?TypedDataCollection $items = null,
    ) {}
}
