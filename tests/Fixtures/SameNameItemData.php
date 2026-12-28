<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Discriminator;
use StdOut\SimpleDataObjects\BaseData;

#[Discriminator('kind', ['billing' => SameNameItem\ItemData::class, 'shipping' => SameNameItem\Heavy\ItemData::class])]
abstract class SameNameItemData extends BaseData {}
