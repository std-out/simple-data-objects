<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use Closure;
use ReflectionClass;

/** @internal */
final class RestrictedConstructor
{
    /** @var array<class-string, Closure(object|class-string, array<mixed>): object> */
    private static array $callers = [];

    /** @param  class-string  $class */
    public static function newExpression(string $class, string $argList): string
    {
        $constructor = new ReflectionClass($class)->getConstructor();

        if ($constructor === null || $constructor->isPublic()) {
            return "new \\{$class}({$argList})";
        }

        $scope = $constructor->isPrivate() ? $constructor->getDeclaringClass()->getName() : $class;

        return "\\StdOut\\SimpleDataObjects\\Support\\RestrictedConstructor::call(\\{$class}::class, \\{$scope}::class, [{$argList}])";
    }

    /**
     * @template T of object
     *
     * @param  T|class-string<T>  $target
     * @param  class-string  $scope
     * @param  array<mixed>  $args
     * @return T
     */
    public static function call(object|string $target, string $scope, #[\SensitiveParameter] array $args): object
    {
        /** @var T */
        return (self::$callers[$scope] ??= Closure::bind(static function (object|string $target, #[\SensitiveParameter] array $args): object {
            if (is_string($target)) {
                return new $target(...$args);
            }

            $target->__construct(...$args);

            return $target;
        }, null, $scope))($target, $args);
    }

    /**
     * @template T of object
     *
     * @param  T|class-string<T>  $target
     * @param  array<mixed>  $args
     * @return T
     */
    public static function retry(#[\SensitiveParameter] \Throwable $e, object|string $target, #[\SensitiveParameter] array $args): object
    {
        $class = is_object($target) ? $target::class : $target;
        $constructor = new ReflectionClass($class)->getConstructor();

        if ($constructor === null || ! $constructor->isPrivate()) {
            throw Redactor::scrubConstructorArguments($e, $class);
        }

        try {
            return self::call($target, $constructor->getDeclaringClass()->getName(), $args);
        } catch (\Throwable $e) {
            throw Redactor::scrubConstructorArguments($e, $class);
        }
    }
}
