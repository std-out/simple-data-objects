<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Casts;

use InvalidArgumentException;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Contracts\ProvidesJsonSchema;
use StdOut\SimpleDataObjects\Support\ScalarString;

final class CommaSeparatedCast implements CastsValue, ProvidesJsonSchema
{
    public function __construct(
        private readonly string $separator = ',',
        private readonly bool $trim = true,
        private readonly ?int $maxItems = null,
    ) {
        if ($maxItems !== null && $maxItems < 1) {
            throw new InvalidArgumentException('CommaSeparatedCast $maxItems must be at least 1.');
        }
    }

    /** @param  array<string, mixed>  $state */
    public static function __set_state(array $state): self
    {
        return new self($state['separator'], $state['trim'], $state['maxItems'] ?? null);
    }

    /** @return list<string>|null */
    public function get(#[\SensitiveParameter] mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $this->maxItems === null || count($value) <= $this->maxItems ? $value : $this->tooMany();
        }

        $str = \is_string($value) ? $value : ScalarString::of($value, 'CommaSeparatedCast');

        if ($str === '') {
            return [];
        }

        if ($this->maxItems === null) {
            $parts = explode($this->separator, $str);
        } elseif (count($parts = explode($this->separator, $str, $this->maxItems + 1)) > $this->maxItems) {
            $this->tooMany();
        }

        return $this->trim ? array_map('trim', $parts) : $parts;
    }

    public function set(#[\SensitiveParameter] mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $joined = implode($this->separator, $value);

        if ($value !== [] && explode($this->separator, $joined) !== array_map(strval(...), array_values($value))) {
            throw new InvalidArgumentException("CommaSeparatedCast cannot write an item that contains the separator '{$this->separator}'.");
        }

        return $joined;
    }

    private function tooMany(): never
    {
        throw new InvalidArgumentException("CommaSeparatedCast accepts at most {$this->maxItems} items.");
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        return ['type' => 'string'];
    }
}
