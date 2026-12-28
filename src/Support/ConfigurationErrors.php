<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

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
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if (isset(self::$marked[$current]) || ($current instanceof \Error && str_starts_with($current->getMessage(), 'Cannot instantiate abstract class '))) {
                return true;
            }
        }

        return false;
    }
}
