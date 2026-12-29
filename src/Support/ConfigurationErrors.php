<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;

/** @internal */
final class ConfigurationErrors
{
    /** @var \WeakMap<\Throwable, true>|null */
    private static ?\WeakMap $marked = null;

    public static function mark(\Throwable $e): \Throwable
    {
        self::$marked ??= new \WeakMap;
        self::$marked[$e] = true;

        return $e;
    }

    public static function caused(\Throwable $e): bool
    {
        return self::cause($e) !== null;
    }

    public static function rethrow(\Throwable $e, ?string $field = null): void
    {
        if (self::caused($e)) {
            throw $field === null || $e instanceof DataHydrationException ? $e : DataHydrationException::invalidValue($field, $e);
        }
    }

    /** @param  class-string  $class */
    public static function rethrowFromConstructor(#[\SensitiveParameter] \Throwable $e, string $class): void
    {
        if (self::caused($e)) {
            throw Redactor::scrubConstructorArguments($e, $class);
        }
    }

    public static function rethrowRedacted(#[\SensitiveParameter] \Throwable $e, string $class, string $field): void
    {
        $cause = self::cause($e);

        if ($cause !== null) {
            throw self::mark(new DataHydrationException("Cannot hydrate sensitive field '{$field}' of {$class}: {$cause->getMessage()}"));
        }
    }

    public static function rethrowCode(ParameterMeta $param, string $classExport): string
    {
        $field = var_export((string) $param->inputNames[0], true);

        return '\\'.self::class.($param->isSensitive ? "::rethrowRedacted(\$e, {$classExport}, {$field});" : "::rethrow(\$e, {$field});")."\n";
    }

    private static function cause(\Throwable $e): ?\Throwable
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if (isset(self::$marked[$current]) || ($current instanceof \Error && str_starts_with($current->getMessage(), 'Cannot instantiate abstract class '))) {
                return $current;
            }
        }

        return null;
    }
}
