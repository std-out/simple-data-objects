<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use DateMalformedStringException;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\ProvidesJsonSchema;
use StdOut\SimpleDataObjects\Support\DateTimeOutput;
use StdOut\SimpleDataObjects\Support\Redactor;
use StdOut\SimpleDataObjects\Support\ScalarString;

final class DateTimeImmutableCast implements CastsValue, ProvidesJsonSchema
{
    private readonly ?string $timezone;

    private readonly bool $outputInTimezone;

    private readonly string $parseFormat;

    /** The output format, so the cast always reads what it writes. */
    private readonly ?string $fallbackParseFormat;

    public function __construct(
        private readonly string $outputFormat = DateTimeInterface::ATOM,
        private readonly ?string $inputFormat = null,
        DateTimeZone|string|null $timezone = null,
        private readonly bool $strict = false,
    ) {
        $this->timezone = $timezone instanceof DateTimeZone ? $timezone->getName() : $timezone;
        $this->outputInTimezone = DateTimeOutput::readsBackInTimezone($outputFormat);
        $this->parseFormat = self::zeroingOmittedFields($inputFormat ?? $outputFormat);
        $this->fallbackParseFormat = $inputFormat === null || $inputFormat === $outputFormat
            ? null
            : self::zeroingOmittedFields($outputFormat);
    }

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self($state['outputFormat'], $state['inputFormat'], $state['timezone'], $state['strict'] ?? false);
    }

    public function get(#[\SensitiveParameter] mixed $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof DateTime) {
            return DateTimeImmutable::createFromMutable($value);
        }

        $value = \is_string($value) ? $value : ScalarString::of($value, 'DateTimeImmutableCast');
        $tz = $this->resolveTimezone();
        $dt = DateTimeImmutable::createFromFormat($this->parseFormat, $value, $tz);

        // PHP rolls a date such as 31/02 over with only a warning.
        if ($dt !== false && DateTimeImmutable::getLastErrors() === false) {
            return $dt;
        }

        if ($this->fallbackParseFormat !== null) {
            $dt = DateTimeImmutable::createFromFormat($this->fallbackParseFormat, $value, $tz);

            if ($dt !== false && DateTimeImmutable::getLastErrors() === false) {
                return $dt;
            }
        }

        if ($this->strict || $this->inputFormat !== null) {
            throw new InvalidArgumentException(
                'Cannot parse "'.Redactor::forValue($value).'" using format "'.($this->inputFormat ?? $this->outputFormat).'".',
            );
        }

        if (trim($value) === '') {
            throw new InvalidArgumentException('An empty string is not a date.');
        }

        try {
            return new DateTimeImmutable($value, $tz);
        } catch (DateMalformedStringException) {
            throw new InvalidArgumentException('Cannot parse "'.Redactor::forValue($value).'" as a date.');
        }
    }

    /** Fields the format leaves out are zeroed rather than taken from the clock. */
    private static function zeroingOmittedFields(string $format): string
    {
        return strpbrk($format, '!|') === false ? '!'.$format : $format;
    }

    public function set(#[\SensitiveParameter] mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $dt = $value instanceof DateTimeInterface ? $value : $this->get($value);

        return $dt === null ? null : DateTimeOutput::format($dt, $this->outputFormat, $this->outputInTimezone, $this->timezone);
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return $this->outputFormat === DateTimeInterface::ATOM
            ? ['type' => 'string', 'format' => 'date-time']
            : ['type' => 'string'];
    }

    private function resolveTimezone(): ?DateTimeZone
    {
        return $this->timezone !== null ? new DateTimeZone($this->timezone) : null;
    }
}
