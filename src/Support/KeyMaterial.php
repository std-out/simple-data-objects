<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use InvalidArgumentException;
use RuntimeException;
use StdOut\SimpleDataObjects\Contracts\EncryptionKeyProvider;

final class KeyMaterial
{
    public const int BYTES = 32;

    public static function resolve(#[\SensitiveParameter] ?string $key, ?string $env, ?string $provider): ?string
    {
        return match (true) {
            ($key !== null) + ($env !== null) + ($provider !== null) > 1 => throw new InvalidArgumentException('Provide exactly one of $key, $env or $provider.'),
            $env !== null => self::fromEnvironment($env),
            $provider !== null => self::fromProvider($provider),
            default => $key,
        };
    }

    public static function strict(#[\SensitiveParameter] string $key, string $label): string
    {
        return self::randomBytes($key) ?? throw new InvalidArgumentException("{$label} must be 32 random bytes, raw or base64-encoded.");
    }

    public static function isRandom(#[\SensitiveParameter] string $key): bool
    {
        return self::randomBytes($key) !== null;
    }

    private static function randomBytes(#[\SensitiveParameter] string $key): ?string
    {
        if (strlen($key) === self::BYTES && ! ctype_print($key)) {
            return $key;
        }

        $encoded = rtrim(strtr($key, '-_', '+/'), '=');
        $decoded = base64_decode($encoded, true);

        // A real encoding of 32 bytes leaves the last character's spare bits zero; a passphrase rarely does.
        return $decoded !== false && strlen($decoded) === self::BYTES && rtrim(base64_encode($decoded), '=') === $encoded ? $decoded : null;
    }

    private static function fromEnvironment(string $env): string
    {
        $key = $_ENV[$env] ?? getenv($env);

        if (! is_string($key) || $key === '') {
            throw new RuntimeException("Environment variable '{$env}' is not set or empty.");
        }

        return $key;
    }

    private static function fromProvider(string $provider): string
    {
        if (! is_subclass_of($provider, EncryptionKeyProvider::class)) {
            throw new InvalidArgumentException("Key provider '{$provider}' must implement ".EncryptionKeyProvider::class.'.');
        }

        $key = (new $provider)->key();

        if ($key === '') {
            throw new RuntimeException("Key provider '{$provider}' returned an empty key.");
        }

        return $key;
    }
}
