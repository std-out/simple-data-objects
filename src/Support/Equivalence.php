<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

/** @internal */
final class Equivalence
{
    public static function between(#[\SensitiveParameter] mixed $a, #[\SensitiveParameter] mixed $b): bool
    {
        if (is_array($a) && is_array($b)) {
            foreach ($a as $key => $value) {
                $other = $b[$key] ?? null;

                if ($value !== $other && ! self::between($value, $other)) {
                    return false;
                }
            }

            return array_keys($a) === array_keys($b);
        }

        return $a === $b
            || (is_object($a) && is_object($b) && $a::class === $b::class && self::equivalentObjects($a, $b));
    }

    private static function equivalentObjects(#[\SensitiveParameter] object $a, #[\SensitiveParameter] object $b): bool
    {
        if ($a instanceof \DateTimeInterface) {
            return $a == $b;
        }

        try {
            return ! $a instanceof \Generator
                && $a == $b
                && self::between(get_mangled_object_vars($a), get_mangled_object_vars($b));
        } catch (\Error) {
            return false;
        }
    }
}
