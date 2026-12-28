<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use Illuminate\Support\Arr;

/** @internal */
final class ValidationInput
{
    /** @var array<string, bool> */
    private array $objects = [];

    /** @var array<string, string> */
    private array $sentKeys = [];

    /** @var array<string, true> */
    private array $mergedKeys = [];

    /** @param  array<string, array<mixed>>  $rules */
    private function __construct(private array $rules) {}

    /**
     * @param  array<mixed>  $data
     * @return array{0: array<mixed>, 1: array<string, array<mixed>>, 2: array<mixed>}
     */
    public static function prepare(ClassMeta $meta, #[\SensitiveParameter] array $data): array
    {
        $input = new self($meta->validationRules);
        $materialized = null;
        $prepared = $input->prepareValidation($meta, $data, '', $materialized);

        [$prepared, $rules] = $input->objects === [] && $input->sentKeys === [] && $input->mergedKeys === []
            ? [$prepared, self::expandCollectionWildcards($prepared, $input->rules)]
            : $input->expandAlongPaths($prepared);

        return [$prepared, InferredEnumRule::resolve($rules), $materialized ?? $data];
    }

    /**
     * @param  array<mixed>  $data
     * @return array{0: array<mixed>, 1: array<string, array<mixed>>}
     */
    private function expandAlongPaths(#[\SensitiveParameter] array $data): array
    {
        $shielded = $data;
        $expanded = [];
        $merged = $this->mergedKeys;

        foreach ($this->rules as $key => $keyRules) {
            $segments = preg_split('/(?<!\\\\)\./', $key) ?: [];

            if (in_array('*', $segments, true) && ! array_all($keyRules, self::isIndexIndependent(...))) {
                $segments = $this->sentSegments($segments);
                $expanded[implode('.', $segments)] = $keyRules;
                $shielded = $this->shieldObjects($shielded, $segments, '');

                continue;
            }

            foreach ($this->explicitKeys($data, $segments, '') as $explicitKey => $isMoved) {
                $explicitRules = $this->objects["{$explicitKey}."] ?? false
                    ? array_values(array_filter($keyRules, static fn (mixed $rule): bool => $rule !== 'array'))
                    : $keyRules;
                $expanded[$explicitKey] = $isMoved || isset($merged[$explicitKey])
                    ? self::mergeRules($expanded[$explicitKey] ?? [], $explicitRules)
                    : $explicitRules;

                if ($isMoved) {
                    $merged[$explicitKey] = true;
                }
            }
        }

        return [$shielded, $expanded];
    }

    /**
     * @param  list<string>  $segments
     * @return array<string, bool>
     */
    private function explicitKeys(#[\SensitiveParameter] mixed $value, array $segments, string $path, bool $isMoved = false): array
    {
        if ($segments === []) {
            return [substr($path, 0, -1) => $isMoved];
        }

        if ($this->objects[$path] ?? false) {
            return [];
        }

        $items = is_array($value) ? $value : [];
        $segment = array_shift($segments);

        if ($segment !== '*') {
            $sent = $this->sentKeys[$path.$segment] ?? $segment;

            return $this->explicitKeys($items[self::inputKey($sent)] ?? null, $segments, "{$path}{$sent}.", $isMoved || $sent !== $segment);
        }

        $keys = [];

        foreach ($items as $index => $item) {
            $keys += $this->explicitKeys($item, $segments, $path.ClassMeta::ruleKey($index).'.', $isMoved);
        }

        return $keys;
    }

    /**
     * @param  list<string>  $segments
     * @return list<string>
     */
    private function sentSegments(array $segments): array
    {
        $path = '';

        foreach ($segments as $i => $segment) {
            if ($segment === '*') {
                break;
            }

            $segments[$i] = $this->sentKeys[$path.$segment] ?? $segment;
            $path .= $segments[$i].'.';
        }

        return $segments;
    }

    /**
     * @template T
     *
     * @param  T  $value
     * @param  list<string>  $segments
     * @return (T is array<mixed> ? array<mixed> : mixed)
     */
    private function shieldObjects(#[\SensitiveParameter] mixed $value, array $segments, string $path): mixed
    {
        if ($segments === []) {
            return $value;
        }

        if (is_object($value)) {
            return $this->objects[$path] ?? false ? new BuiltValue : null;
        }

        if (! is_array($value)) {
            return $value;
        }

        $segment = array_shift($segments);

        foreach ($segment === '*' ? array_keys($value) : [self::inputKey($segment)] as $key) {
            $ruleKey = ClassMeta::ruleKey($key);
            $sent = $this->sentKeys[$path.$ruleKey] ?? $ruleKey;
            $item = $value[self::inputKey($sent)] ?? null;

            if ($item !== null) {
                $value[$key] = $this->shieldObjects($item, $segments, "{$path}{$sent}.");
            }
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $rules
     * @param  array<mixed>  $added
     * @return array<mixed>
     */
    private static function mergeRules(array $rules, array $added): array
    {
        return [...$rules, ...array_filter($added, static fn (mixed $rule): bool => ! in_array($rule, $rules, true))];
    }

    /**
     * @param  array<mixed>  $data
     * @param  array<string, array<mixed>>  $rules
     * @return array<string, array<mixed>>
     */
    private static function expandCollectionWildcards(#[\SensitiveParameter] array $data, array $rules): array
    {
        $expanded = [];

        foreach ($rules as $key => $keyRules) {
            $star = strpos($key, '.*');
            $suffix = $star === false ? '' : substr($key, $star + 2);
            $items = $star === false ? null : Arr::get($data, substr($key, 0, $star));

            if (! is_array($items)
                || ($suffix !== '' && $suffix[0] !== '.')
                || str_contains($suffix, '*')
                || ! array_all($items, static fn (mixed $item): bool => is_array($item))
                || ! array_all($keyRules, self::isIndexIndependent(...))) {
                $expanded[$key] = $keyRules;

                continue;
            }

            $prefix = substr($key, 0, $star + 1);

            foreach (array_keys($items) as $index) {
                $expanded[$prefix.$index.$suffix] = $keyRules;
            }
        }

        return $expanded;
    }

    private static function inputKey(string $ruleKey): string
    {
        return str_replace('\\.', '.', $ruleKey);
    }

    private static function isIndexIndependent(mixed $rule): bool
    {
        return ! is_string($rule) || (! str_contains($rule, '*') && ! str_starts_with($rule, 'distinct'));
    }

    /**
     * @param  array<mixed>  $data
     * @param  array<mixed>|null  $materialized
     * @param  array<mixed>|null  $source
     * @param  list<ClassMeta>  $enclosing
     * @return array<mixed>
     */
    private function prepareValidation(ClassMeta $meta, #[\SensitiveParameter] array $data, string $prefix, #[\SensitiveParameter] ?array &$materialized, #[\SensitiveParameter] ?array $source = null, array $enclosing = [], bool $addsRules = false): array
    {
        $source ??= $data;
        $sent = [];
        $movedKeys = [];

        foreach ($meta->validationAliases as $primary => $aliases) {
            if (array_key_exists($primary, $source)) {
                continue;
            }

            $alias = array_find($aliases, static fn (string|int $alias): bool => array_key_exists($alias, $source));

            if ($alias === null) {
                continue;
            }

            if ($enclosing !== []) {
                $sent[$primary] = $alias;
            }

            if (self::readsKey($enclosing, $primary)) {
                $this->addRulesUnder($meta, $prefix, $primary, $alias);
                $movedKeys[] = ClassMeta::ruleKey($primary);

                continue;
            }

            if ($enclosing !== []) {
                $this->sentKeys[$prefix.ClassMeta::ruleKey($primary)] = ClassMeta::ruleKey($alias);
            }

            $data[$primary] = $data[$alias];
        }

        if ($addsRules) {
            $this->addRules($meta, $data, $prefix, $movedKeys);
        }

        if (! $meta->cascadesNestedRules) {
            return $data;
        }

        foreach ($meta->parameters as $param) {
            if (OutputOnlyParameter::is($param)) {
                continue;
            }

            $name = $sent[$param->inputNames[0]] ?? $param->inputNames[0];
            $path = $prefix.ClassMeta::ruleKey($name);
            $presenceDependent = $param->allowsNull || $param->hasDefault || $param->isOptional;

            if ($param->flatten) {
                if (! $presenceDependent || ! ValueCaster::flattenAbsent($param, $source)) {
                    $data = $this->prepareNestedValidation((string) $param->nestedDataClass, $data, $prefix, $materialized, $source, [...$enclosing, $meta], $presenceDependent);
                }

                continue;
            }

            if (! isset($data[$name])) {
                continue;
            }

            $replacement = null;

            if (! is_array($data[$name])) {
                $normalized = self::normalizeNested($param, $data[$name]);

                if ($normalized === null) {
                    if (is_object($data[$name])) {
                        $this->objects["{$path}."] = is_a($data[$name], (string) $param->nestedDataClass);
                    }

                    continue;
                }

                if ($data[$name] instanceof \Generator || ($param->caster === null && $data[$name] instanceof \Traversable)) {
                    $replacement = $normalized;
                }

                $data[$name] = $normalized;
            }

            if ($param->nestedDataClass !== null) {
                if ($presenceDependent) {
                    foreach (MetadataRegistry::get($param->nestedDataClass)->validationRules as $suffix => $keyRules) {
                        $this->rules["{$path}.{$suffix}"] = $keyRules;
                    }
                }

                $data[$name] = $this->prepareNestedValidation($param->nestedDataClass, $data[$name], "{$path}.", $replacement);
            } elseif ($param->dataCollectionClass !== null) {
                if ($presenceDependent) {
                    foreach (MetadataRegistry::get($param->dataCollectionClass)->validationRules as $suffix => $keyRules) {
                        $this->rules["{$path}.*.{$suffix}"] = $keyRules;
                    }
                }

                $items = $data[$name];

                foreach ($items as $index => $raw) {
                    $itemPrefix = "{$path}.".ClassMeta::ruleKey($index).'.';
                    $item = is_array($raw) ? $raw : self::normalizeItem($param->dataCollectionClass, $raw);

                    if ($item !== null) {
                        $itemReplacement = $raw instanceof \Traversable ? $item : null;
                        $data[$name][$index] = $this->prepareNestedValidation($param->dataCollectionClass, $item, $itemPrefix, $itemReplacement);

                        if ($itemReplacement !== null) {
                            $replacement ??= $items;
                            $replacement[$index] = $itemReplacement;
                        }
                    } elseif (is_object($raw)) {
                        $this->objects[$itemPrefix] = $raw instanceof $param->dataCollectionClass;
                    }
                }
            }

            if ($replacement !== null) {
                $materialized ??= $source;
                $materialized[array_find($param->inputNames, static fn (string|int $key): bool => array_key_exists($key, $source))] = $replacement;
            }
        }

        return $data;
    }

    /**
     * @param  array<mixed>  $data
     * @param  array<mixed>|null  $materialized
     * @param  array<mixed>|null  $source
     * @param  list<ClassMeta>  $enclosing
     * @return array<mixed>
     */
    private function prepareNestedValidation(string $class, #[\SensitiveParameter] array $data, string $prefix, #[\SensitiveParameter] ?array &$materialized, #[\SensitiveParameter] ?array $source = null, array $enclosing = [], bool $addsRules = false): array
    {
        $meta = MetadataRegistry::get($class);

        if ($meta->discriminatorField !== null) {
            $target = $meta->resolveDiscriminatedClass($data);

            if ($target === null) {
                $this->objects[$prefix] = false;

                return $data;
            }

            $meta = MetadataRegistry::get($target);

            if (! $addsRules) {
                foreach ($meta->validationRules as $key => $rule) {
                    $this->rules[$prefix.$key] = $rule;
                }
            }
        }

        return $this->prepareValidation($meta, $data, $prefix, $materialized, $source, $enclosing, $addsRules);
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $movedKeys
     */
    private function addRules(ClassMeta $meta, #[\SensitiveParameter] array $data, string $prefix, array $movedKeys): void
    {
        foreach ($meta->validationRules as $key => $keyRules) {
            if (array_any($movedKeys, static fn (string $moved): bool => self::isAtOrUnder($key, $moved))) {
                continue;
            }

            $rules = $this->rules[$prefix.$key] ?? [];
            $isAbsent = ! array_key_exists(self::inputKey((string) preg_replace('/(?<!\\\\)\..*/s', '', $key)), $data);

            $this->rules[$prefix.$key] = match (true) {
                $isAbsent && in_array('sometimes', $rules, true) => $keyRules,
                $isAbsent && $rules !== [] && in_array('sometimes', $keyRules, true) => $rules,
                default => self::mergeRules($rules, $keyRules),
            };
        }
    }

    private static function isAtOrUnder(string $key, string $parent): bool
    {
        return $key === $parent || str_starts_with($key, "{$parent}.");
    }

    private function addRulesUnder(ClassMeta $meta, string $prefix, string|int $primary, string|int $alias): void
    {
        $from = ClassMeta::ruleKey($primary);
        $to = $prefix.ClassMeta::ruleKey($alias);

        foreach ($meta->validationRules as $key => $keyRules) {
            if (self::isAtOrUnder($key, $from)) {
                $sentKey = $to.substr($key, strlen($from));
                $this->rules[$sentKey] = self::mergeRules($this->rules[$sentKey] ?? [], $keyRules);
                $this->mergedKeys[$sentKey] = true;
            }
        }
    }

    /**
     * Hydration accepts a nested value as JSON, stdClass, Arrayable or
     * Traversable too, so validation must see it in the same array form.
     *
     * @return array<mixed>|null null when hydration would not read it as data
     */
    private static function normalizeNested(ParameterMeta $param, #[\SensitiveParameter] mixed $value): ?array
    {
        if ($param->nestedDataClass !== null) {
            return self::normalizeItem($param->nestedDataClass, $value);
        }

        if ($param->dataCollectionClass !== null && $value instanceof \Traversable) {
            return self::collectItems($value);
        }

        return null;
    }

    /**
     * @param  \Traversable<mixed, mixed>  $items
     * @return array<mixed>
     */
    private static function collectItems(#[\SensitiveParameter] \Traversable $items): array
    {
        $list = [];
        $keyed = [];

        foreach ($items as $key => $item) {
            $list[] = $item;

            if (is_int($key) || is_string($key)) {
                $keyed[$key] = $item;
            }
        }

        return count($keyed) === count($list) ? $keyed : $list;
    }

    /** @return array<mixed>|null */
    private static function normalizeItem(string $class, #[\SensitiveParameter] mixed $value): ?array
    {
        if ($value instanceof $class) {
            return null;
        }

        try {
            return InputNormalizer::normalize($class, $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param  list<ClassMeta>  $classes */
    private static function readsKey(array $classes, string|int $key): bool
    {
        return array_any($classes, static fn (ClassMeta $meta): bool => array_any(
            $meta->parameters,
            static fn (ParameterMeta $param): bool => ! $param->flatten && in_array($key, $param->inputNames, true),
        ));
    }
}
