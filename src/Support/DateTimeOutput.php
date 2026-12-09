<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * A string formatted with a time of day but no offset is read back in the
 * cast's timezone, so it must be written in that timezone too. Formats with
 * an offset already round-trip, and date-only formats name a calendar day.
 */
final class DateTimeOutput
{
    private const string ZONE_CHARACTERS = 'ecOPpTrU';

    private const string TIME_CHARACTERS = 'aABgGhHisuv';

    public static function readsBackInTimezone(string $format): bool
    {
        $hasTime = false;

        for ($i = 0, $length = strlen($format); $i < $length; $i++) {
            $char = $format[$i];

            if ($char === '\\') {
                $i++;
            } elseif (str_contains(self::ZONE_CHARACTERS, $char)) {
                return false;
            } elseif (str_contains(self::TIME_CHARACTERS, $char)) {
                $hasTime = true;
            }
        }

        return $hasTime;
    }

    public static function format(DateTimeInterface $value, string $format, bool $convert, ?string $timezone): string
    {
        if ($convert) {
            $value = DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone($timezone ?? date_default_timezone_get()));
        }

        return $value->format($format);
    }
}
