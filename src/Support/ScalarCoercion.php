<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use BackedEnum;
use InvalidArgumentException;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;

final class ScalarCoercion
{
    private const float INT_LIMIT = 9.2233720368547758E18;

    /** @var array<class-string<BackedEnum>, string> */
    private static array $backingTypes = [];

    public static function coerce(#[\SensitiveParameter] mixed $value, string $type, string $field): int|float|string|bool
    {
        $coerced = match ($type) {
            'int' => self::toInt($value),
            'float' => self::toFloat($value),
            'string' => self::toString($value),
            default => is_bool($value) ? $value : (is_string($value) || is_int($value) ? filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) : null),
        };

        return $coerced ?? throw DataHydrationException::invalidValue(
            $field,
            new InvalidArgumentException('Cannot convert '.(is_float($value) && ! is_finite($value) ? 'INF or NAN' : get_debug_type($value))." to {$type} without loss."),
        );
    }

    /**
     * The case backed by the value, read like a property of the backing type,
     * so '2' finds an int case and 5 a string case; null when none matches.
     *
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enumClass
     * @return T|null
     */
    public static function toBackedCase(string $enumClass, #[\SensitiveParameter] mixed $value): ?BackedEnum
    {
        $type = self::$backingTypes[$enumClass] ??= (string) new \ReflectionEnum($enumClass)->getBackingType();
        $backing = $type === 'int' ? self::toInt($value) : self::toString($value);

        return $backing === null ? null : $enumClass::tryFrom($backing);
    }

    private static function toString(#[\SensitiveParameter] mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) || $value instanceof \Stringable ? (string) $value : null;
    }

    public static function toInt(#[\SensitiveParameter] mixed $value): ?int
    {
        return match (true) {
            is_int($value) => $value,
            is_float($value) => $value >= -self::INT_LIMIT && $value < self::INT_LIMIT && $value === (float) (int) $value ? (int) $value : null,
            is_string($value) => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            default => null,
        };
    }

    public static function toFloat(#[\SensitiveParameter] mixed $value): int|float|null
    {
        return match (true) {
            is_int($value) => $value,
            (is_float($value) || (is_string($value) && is_numeric($value))) && is_finite((float) $value) => (float) $value,
            default => null,
        };
    }
}
