<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use InvalidArgumentException;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\ProvidesJsonSchema;
use StdOut\SimpleDataObjects\Support\Redactor;
use StdOut\SimpleDataObjects\Support\ScalarString;

final class UuidCast implements CastsValue, ProvidesJsonSchema
{
    private const string PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self;
    }

    public function get(#[\SensitiveParameter] mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $uuid = \is_string($value) ? $value : ScalarString::of($value, 'UuidCast');

        if (! preg_match(self::PATTERN, $uuid)) {
            throw new InvalidArgumentException('"'.Redactor::forMessage($uuid).'" is not a valid RFC 4122 UUID.');
        }

        return strtolower($uuid);
    }

    public function set(#[\SensitiveParameter] mixed $value): ?string
    {
        return $this->get($value);
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return ['type' => 'string', 'format' => 'uuid'];
    }
}
