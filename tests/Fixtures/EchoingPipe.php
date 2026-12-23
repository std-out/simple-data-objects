<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Contracts\DataPipe;

final class EchoingPipe implements DataPipe
{
    public function handle(#[\SensitiveParameter] array $data, string $dataClass, callable $next): array
    {
        throw new \RuntimeException("Rejected {$data['name']}");
    }
}
