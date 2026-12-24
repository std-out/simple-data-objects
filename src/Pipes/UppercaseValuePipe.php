<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Pipes;

use StdOut\SimpleDataObjects\Contracts\ValuePipe;

final class UppercaseValuePipe implements ValuePipe
{
    public function handle(#[\SensitiveParameter] mixed $value, string $paramName, callable $next): mixed
    {
        return $next(is_string($value) ? mb_strtoupper($value, 'UTF-8') : $value);
    }
}
