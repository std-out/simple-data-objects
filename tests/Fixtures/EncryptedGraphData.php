<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\DataCollection;
use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Hidden;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\TypedDataCollection;

final class EncryptedGraphData extends BaseData
{
    /**
     * @param  TypedDataCollection<SecretData>  $items
     * @param  array<string, mixed>  $history
     */
    public function __construct(
        public readonly string $label,
        #[Flatten]
        public readonly SecretData $flat,
        public readonly SecretData $nested,
        #[DataCollection(SecretData::class)]
        public readonly TypedDataCollection $items,
        public readonly array $history = [],
        #[Hidden(except: ['storage'])]
        public readonly ?SecretData $archived = null,
    ) {}
}
