<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

/**
 * Maps SchemaGenerator's per-field JSON Schema fragments to TypeScript —
 * one `export interface` per concrete class, one `export type` union per
 * #[Discriminator] parent. Field optionality (`?:`) follows Optional (1.7),
 * not the JSON Schema "required" list: unlike hydration-required, a
 * nullable-but-always-present field is never omitted from toArray() output,
 * so it stays a required TS key typed `| null`.
 */
final class TypeScriptGenerator
{
    /** @param list<class-string> $classes */
    public static function generate(array $classes): string
    {
        $defs = [];
        $fields = [];
        $targets = [];

        foreach ($classes as $class) {
            $meta = MetadataRegistry::get($class);

            if ($meta->discriminatorField !== null) {
                $targets[$class] = self::targets($meta);
            } else {
                $fields[$class] = self::fields($meta, $defs);
            }
        }

        $names = SchemaNames::unique([...$classes, ...array_keys($defs), ...array_merge(...array_values($targets))]);
        $output = '';

        foreach ($classes as $class) {
            $output .= isset($targets[$class])
                ? "export type {$names[$class]} = ".implode(' | ', array_map(static fn (string $target): string => $names[$target], $targets[$class])).";\n\n"
                : self::interfaceFor($names[$class], $fields[$class], MetadataRegistry::get($class)->computed, $names);
        }

        return $output;
    }

    /**
     * @param  array<string, array{0: array<string, mixed>, 1: bool}>  $fields
     * @param  array<string, string>  $computed
     * @param  array<string, string>  $names
     */
    private static function interfaceFor(string $interface, array $fields, array $computed, array $names): string
    {
        $lines = [];

        foreach ($fields as $name => [$schema, $optional]) {
            $lines[] = '  '.self::propertyKey((string) $name).($optional ? '?' : '').': '.self::tsType(SchemaNames::rename($schema, $names)).';';
        }

        foreach ($computed as $key) {
            $lines[] = '  '.self::propertyKey($key).': unknown;';
        }

        $body = implode("\n", $lines);

        return "export interface {$interface} {\n{$body}\n}\n\n";
    }

    /**
     * @param  array<string, array<string, mixed>>  $defs
     * @return array<string, array{0: array<string, mixed>, 1: bool}> output name => [schema, isOptional]
     */
    private static function fields(ClassMeta $meta, array &$defs, bool $absentWhenNull = false): array
    {
        $fields = [];

        foreach ($meta->parameters as $param) {
            if ($param->isHidden) {
                continue;
            }

            // A null flattened value writes none of its fields.
            if ($param->flatten) {
                $fields = [...$fields, ...self::fields(MetadataRegistry::get($param->nestedDataClass), $defs, $absentWhenNull || $param->allowsNull)];

                continue;
            }

            $schema = SchemaGenerator::fieldSchema($param, $defs);

            // #[IgnoreIfNull] drops the key instead of writing null.
            $fields[$param->outputName] = $param->ignoreIfNull
                ? [self::withoutNull($schema), true]
                : [$schema, $param->isOptional || $absentWhenNull];
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function withoutNull(array $schema): array
    {
        if (isset($schema['oneOf'])) {
            $members = array_values(array_filter($schema['oneOf'], static fn (array $member): bool => $member !== ['type' => 'null']));

            return count($members) === 1 ? $members[0] : ['oneOf' => $members];
        }

        if (is_array($schema['type'] ?? null)) {
            $types = array_values(array_filter($schema['type'], static fn (string $type): bool => $type !== 'null'));
            $schema['type'] = count($types) === 1 ? $types[0] : $types;
        }

        if (isset($schema['enum'])) {
            $schema['enum'] = array_values(array_filter($schema['enum'], static fn (mixed $value): bool => $value !== null));
        }

        return $schema;
    }

    private static function propertyKey(string $name): string
    {
        return preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/D', $name) === 1
            ? $name
            : "'".addcslashes($name, "'\\")."'";
    }

    /** @return list<class-string> */
    private static function targets(ClassMeta $meta): array
    {
        $classes = $meta->discriminatorMap;

        if ($meta->discriminatorFallback !== null) {
            $classes[] = $meta->discriminatorFallback;
        }

        return array_values(array_unique($classes));
    }

    /** @param  array<string, mixed>  $schema */
    private static function tsType(array $schema): string
    {
        $type = $schema['type'] ?? null;

        if (is_array($type) && in_array('null', $type, true)) {
            $inner = $schema;
            $inner['type'] = array_values(array_filter($type, static fn (string $t): bool => $t !== 'null'))[0] ?? null;

            if (isset($inner['enum'])) {
                $inner['enum'] = array_values(array_filter($inner['enum'], static fn (mixed $v): bool => $v !== null));
            }

            return self::tsType($inner).' | null';
        }

        if (isset($schema['oneOf'])) {
            return implode(' | ', array_map(self::tsType(...), $schema['oneOf']));
        }

        if (isset($schema['enum'])) {
            return implode(' | ', array_map(
                static fn (int|float|string $v): string => is_string($v) ? "'".addslashes($v)."'" : (string) $v,
                $schema['enum'],
            ));
        }

        if (isset($schema['$ref'])) {
            $pos = strrpos((string) $schema['$ref'], '/');

            return $pos === false ? $schema['$ref'] : substr((string) $schema['$ref'], $pos + 1);
        }

        if ($type === 'array' && isset($schema['items'])) {
            return self::tsType($schema['items']).'[]';
        }

        return match ($type) {
            'integer', 'number' => 'number',
            'string' => 'string',
            'boolean' => 'boolean',
            'null' => 'null',
            'array' => 'unknown[]',
            default => 'unknown',
        };
    }
}
