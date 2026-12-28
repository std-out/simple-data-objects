<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class HookedPropertiesData extends BaseData
{
    private float $celsius = 0.0;

    private string $secret = '';

    public float $fahrenheit {
        get => $this->celsius * 1.8 + 32;
        set {
            $this->celsius = ($value - 32) / 1.8;
        }
    }

    public string $name {
        get => ucfirst($this->name);
    }

    public string $code {
        set => strtoupper($value);
    }

    public string $password {
        set {
            $this->secret = strrev($value);
        }
    }

    public function secret(): string
    {
        return $this->secret;
    }
}
