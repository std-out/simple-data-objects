<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

final class PrivatePropertiesRedeclaredData extends PrivatePropertiesData
{
    public function __construct(private readonly ?string $token, string $name)
    {
        parent::__construct('parent', 'secret', null, $name);
    }

    public function ownToken(): ?string
    {
        return $this->token;
    }
}
