<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Laravel;

use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\ConfigurationErrors;

/** @internal */
final class RequestBinding
{
    /**
     * @param  class-string  $class
     * @param  array<mixed>  $parameters
     */
    public static function resolve(string $class, Container $container, array $parameters): object
    {
        if ($parameters !== []) {
            return $container->build($class);
        }

        $request = $container->make(Request::class);

        try {
            return $class::fromRequest($request);
        } catch (DataHydrationException $e) {
            throw ! ConfigurationErrors::caused($e) && $container->make('config')->get('simple-data-objects.hydration_errors_as_422', false)
                ? self::validationException($class, $request->all()) ?? $e
                : $e;
        }
    }

    /**
     * @param  class-string  $class
     * @param  array<mixed>  $input
     */
    private static function validationException(string $class, #[\SensitiveParameter] array $input): ?ValidationException
    {
        $errors = $class::fromValidatedResult($input)->errors();

        return $errors === []
            ? null
            : ValidationException::withMessages(array_fill_keys(array_keys($errors), 'Input could not be processed.'));
    }
}
