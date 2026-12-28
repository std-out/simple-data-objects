<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Laravel;

use Illuminate\Container\Container;
use Illuminate\Http\Request;

/** @internal */
final class RequestBinding
{
    /**
     * @param  class-string  $class
     * @param  array<mixed>  $parameters
     */
    public static function resolve(string $class, Container $container, array $parameters): object
    {
        return $parameters === []
            ? $class::fromRequest($container->make(Request::class))
            : $container->build($class);
    }
}
