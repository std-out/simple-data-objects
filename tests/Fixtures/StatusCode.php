<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

enum StatusCode: string
{
    case Ok = '200';
    case NotFound = '404';
}
