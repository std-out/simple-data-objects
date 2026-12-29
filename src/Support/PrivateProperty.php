<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use Closure;

/** @internal */
final class PrivateProperty
{
    /** @var array<class-string, Closure(object, string): mixed> */
    private static array $readers = [];

    /** @var array<class-string, Closure(object, array<string, mixed>): void> */
    private static array $writers = [];

    /** @var array<class-string, array<string, class-string>> */
    private static array $setterOwners = [];

    /** @param  class-string  $owner */
    public static function read(object $data, string $owner, string $name): mixed
    {
        return (self::$readers[$owner] ??= Closure::bind(static fn (object $data, string $name): mixed => $data->{$name}, null, $owner))($data, $name);
    }

    /**
     * @param  class-string  $scope
     * @param  array<string, mixed>  $values
     */
    public static function write(object $data, string $scope, #[\SensitiveParameter] array $values): void
    {
        (self::$writers[$scope] ??= Closure::bind(static function (object $data, #[\SensitiveParameter] array $values): void {
            foreach ($values as $name => $value) {
                $data->{$name} = $value;
            }
        }, null, $scope))($data, $values);
    }

    /** @param  array<string, mixed>  $values */
    public static function writeExtras(object $data, #[\SensitiveParameter] array $values): void
    {
        $class = $data::class;

        try {
            foreach (self::$setterOwners[$class] ??= self::setterOwners($class, array_keys($values)) as $name => $owner) {
                self::write($data, $owner, [$name => $values[$name]]);
                unset($values[$name]);
            }

            self::write($data, $class, $values);
        } catch (\Throwable $e) {
            throw SetHook::redacted($e, $class);
        }
    }

    /** @return array<string, mixed> */
    public static function values(object $data, string $name): array
    {
        $mangled = get_mangled_object_vars($data);
        $private = [];

        for ($class = $data::class; $class !== false; $class = get_parent_class($class)) {
            $prefix = "\0{$class}\0";

            foreach ($mangled as $key => $value) {
                if (str_starts_with((string) $key, $prefix)) {
                    $private += [substr((string) $key, strlen($prefix)) => $value];
                }
            }
        }

        if (! array_key_exists($name, $private)) {
            throw VariadicConstructor::isMarker($name)
                ? VariadicConstructor::error($data::class)
                : new \InvalidArgumentException(sprintf('Cannot copy %s: no property holds the value of "%s" — pass it to with().', $data::class, $name));
        }

        return $private;
    }

    public static function isReadable(string $class, string $name): bool
    {
        return self::readable($class, $name) !== null;
    }

    public static function readable(string $class, string $name): ?\ReflectionProperty
    {
        $owner = self::owner($class, $name);

        if ($owner === null) {
            return null;
        }

        $property = new \ReflectionProperty($owner, $name);

        return ! $property->isStatic() && (! $property->isVirtual() || $property->hasHook(\PropertyHookType::Get)) ? $property : null;
    }

    public static function isWritable(string $class, string $name): bool
    {
        $property = new \ReflectionProperty($class, $name);

        return ! $property->isVirtual() || $property->hasHook(\PropertyHookType::Set);
    }

    public static function readExpression(string $class, string $name): string
    {
        $owner = self::owner($class, $name) ?? $class;

        return $owner === $class
            ? "\$o->{$name}"
            : "\\StdOut\\SimpleDataObjects\\Support\\PrivateProperty::read(\$o, \\{$owner}::class, '{$name}')";
    }

    public static function holdsScalar(string $class, string $name): bool
    {
        $owner = self::owner($class, $name);
        $type = $owner === null ? null : new \ReflectionProperty($owner, $name)->getType();

        return $type instanceof \ReflectionNamedType && in_array($type->getName(), ['int', 'float', 'string', 'bool'], true);
    }

    public static function owner(string $class, string $name): ?string
    {
        for ($owner = $class; $owner !== false; $owner = get_parent_class($owner)) {
            if (property_exists($owner, $name)) {
                return $owner;
            }
        }

        return null;
    }

    /** @return class-string|null */
    public static function setterOwner(string $class, string $name): ?string
    {
        $property = new \ReflectionProperty($class, $name);
        $owner = $property->getDeclaringClass()->getName();

        return $property->isPrivateSet() && $owner !== $class ? $owner : null;
    }

    /**
     * @param  list<string>  $names
     * @return array<string, class-string>
     */
    private static function setterOwners(string $class, array $names): array
    {
        $owners = [];

        foreach ($names as $name) {
            $owner = self::setterOwner($class, $name);

            if ($owner !== null) {
                $owners[$name] = $owner;
            }
        }

        return $owners;
    }
}
