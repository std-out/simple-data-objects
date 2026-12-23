<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Discriminator;

#[Discriminator('type', ['child' => StrictInheritedDiscriminatorChildData::class])]
abstract class StrictInheritedDiscriminatorData extends StrictApiData {}
