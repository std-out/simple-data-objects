<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Contracts\DataPipe;

final class MisconfiguredPipe implements DataPipe
{
    public function handle(#[\SensitiveParameter] array $data, string $dataClass, callable $next): array
    {
        return VariadicConstructorData::from($data)->toArray();
    }
}
