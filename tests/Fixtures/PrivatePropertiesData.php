<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

class PrivatePropertiesData extends BaseData
{
    public function __construct(
        private readonly ?string $token,
        private readonly string $secret,
        protected readonly ?string $note,
        public readonly string $name,
    ) {}

    /** @return array{0: ?string, 1: string, 2: ?string, 3: string} */
    public function values(): array
    {
        return [$this->token, $this->secret, $this->note, $this->name];
    }
}
