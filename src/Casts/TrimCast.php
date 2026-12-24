<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\ProvidesJsonSchema;
use StdOut\SimpleDataObjects\Support\ScalarString;

final class TrimCast implements CastsValue, ProvidesJsonSchema
{
    public const string LOWERCASE = 'lowercase';

    public const string UPPERCASE = 'uppercase';

    public function __construct(
        private readonly ?string $transform = null,
    ) {}

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self($state['transform']);
    }

    public function get(#[\SensitiveParameter] mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $str = trim(\is_string($value) ? $value : ScalarString::of($value, 'TrimCast'));

        return match ($this->transform) {
            self::LOWERCASE => mb_strtolower($str, 'UTF-8'),
            self::UPPERCASE => mb_strtoupper($str, 'UTF-8'),
            default => $str,
        };
    }

    public function set(#[\SensitiveParameter] mixed $value): ?string
    {
        return $this->get($value);
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return ['type' => 'string'];
    }
}
