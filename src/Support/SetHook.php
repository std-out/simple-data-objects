<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;

/** @internal */
final class SetHook
{
    public static function exists(string $class, string $name): bool
    {
        $owner = PrivateProperty::owner($class, $name);

        return $owner !== null && new \ReflectionProperty($owner, $name)->hasHook(\PropertyHookType::Set);
    }

    /**
     * @param  array{0: string, 1: string}  $write
     * @return array{0: string, 1: string}
     */
    public static function redactedWrite(string $class, ParameterMeta $param, array $write): array
    {
        if (! self::isSensitive($class, $param)) {
            return $write;
        }

        $failure = '\\'.self::class.'::failure($e, '.var_export($class, true).', '.var_export((string) $param->inputNames[0], true).')';

        return [
            '    $h = ',
            ";\n    try {\n    {$write[0]}\$h{$write[1]}    } catch (\\Throwable \$e) {\n        throw {$failure};\n    }\n",
        ];
    }

    public static function constructorError(string $class, ClassMeta $meta): string
    {
        return array_any($meta->parameters, static fn (ParameterMeta $p): bool => $p->viaConstructor && self::isSensitive($class, $p))
            ? '\\'.self::class."::redacted(\$e, \\{$class}::class)"
            : '$e';
    }

    /** @param  class-string  $class */
    public static function redacted(#[\SensitiveParameter] \Throwable $e, string $class): \Throwable
    {
        $fields = [];

        foreach (MetadataRegistry::get($class)->parameters as $param) {
            if ($param->isSensitive) {
                $fields["\${$param->phpName}::set"] = (string) $param->inputNames[0];
            }
        }

        for ($current = $fields === [] ? null : $e; $current !== null; $current = $current->getPrevious()) {
            foreach ($current->getTrace() as $frame) {
                if (isset($frame['class'], $fields[$frame['function']]) && is_a($class, $frame['class'], true)) {
                    return self::failure($e, $class, $fields[$frame['function']]);
                }
            }
        }

        return $e;
    }

    public static function failure(#[\SensitiveParameter] \Throwable $e, string $class, string $field): DataHydrationException
    {
        try {
            ConfigurationErrors::rethrowRedacted($e, $class, $field);
        } catch (DataHydrationException $configurationError) {
            return $configurationError;
        }

        return DataHydrationException::invalidSensitiveValue($class, $field);
    }

    private static function isSensitive(string $class, ParameterMeta $param): bool
    {
        return $param->isSensitive && self::exists($class, $param->phpName);
    }
}
