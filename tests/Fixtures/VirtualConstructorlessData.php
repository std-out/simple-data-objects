<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class VirtualConstructorlessData extends BaseData
{
    public int $total {
        get => $this->price * $this->quantity;
    }

    public int $price;

    public int $quantity = 1;
}
