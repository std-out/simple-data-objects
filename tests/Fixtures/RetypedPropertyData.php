<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

class RetypedPropertyData extends BaseData
{
    public readonly Status $status;

    public string $label;

    public function __construct(string $status, mixed $label)
    {
        $this->status = Status::from($status);
        $this->label = $label;
    }
}
