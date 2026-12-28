<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

/** @internal */
final class SchemaNames
{
    private const string REF_PREFIX = '#/$defs/';

    /**
     * @param  list<string>  $classes
     * @return array<string, string> class => short name, prefixed with as many namespace segments as it takes to be unique
     */
    public static function unique(array $classes): array
    {
        $names = array_combine($classes, array_map(SchemaGenerator::defKey(...), $classes));
        $taken = array_count_values($names);
        $colliding = array_filter($names, static fn (string $name): bool => $taken[$name] > 1);

        for ($depth = 2; $colliding !== []; $depth++) {
            $candidates = [];

            foreach (array_keys($colliding) as $index => $class) {
                $segments = explode('\\', $class);
                $name = implode('_', array_slice($segments, -$depth));
                $candidates[$class] = $depth > count($segments) ? $name.'_'.($depth + $index) : $name;
            }

            $counts = array_count_values($candidates);

            foreach ($candidates as $class => $name) {
                if ($counts[$name] === 1 && ! isset($taken[$name])) {
                    $names[$class] = $name;
                    $taken[$name] = 1;
                    unset($colliding[$class]);
                }
            }
        }

        return $names;
    }

    public static function ref(string $class): string
    {
        return self::REF_PREFIX.$class;
    }

    /**
     * @param  array<mixed>  $schema
     * @param  array<string, string>  $names
     * @return array<mixed>
     */
    public static function rename(array $schema, array $names): array
    {
        foreach ($schema as $key => $value) {
            if (is_array($value)) {
                $schema[$key] = self::rename($value, $names);
            } elseif ($key === '$ref' && is_string($value) && str_starts_with($value, self::REF_PREFIX)) {
                $class = substr($value, strlen(self::REF_PREFIX));
                $schema[$key] = self::ref($names[$class] ?? $class);
            }
        }

        return $schema;
    }
}
