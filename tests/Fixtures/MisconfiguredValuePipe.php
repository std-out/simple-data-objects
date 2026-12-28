<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Contracts\ValuePipe;

final class MisconfiguredValuePipe implements ValuePipe
{
    public function handle(#[\SensitiveParameter] mixed $value, string $paramName, callable $next): mixed
    {
        return VariadicConstructorData::from([]);
    }
}
