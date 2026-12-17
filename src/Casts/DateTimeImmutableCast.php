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
        return new self($state['outputFormat'], $state['inputFormat'], $state['timezone']);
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

        if ($this->inputFormat !== null) {
            throw new InvalidArgumentException(
                'Cannot parse "'.Redactor::forMessage($value)."\" using format \"{$this->inputFormat}\".",
            );
        }

        try {
            return new DateTimeImmutable($value, $tz);
        } catch (DateMalformedStringException $e) {
            throw new InvalidArgumentException(Redactor::forMessage($e->getMessage()));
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
