<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

use BackedEnum;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Optional;
use StdOut\SimpleDataObjects\TypedDataCollection;
use UnitEnum;

final class ValueCaster
{
    /** @var array<string, array<string|int, true>> */
    private static array $flattenKeys = [];

    public static function cast(ParameterMeta $meta, #[\SensitiveParameter] mixed $value): mixed
    {
        if ($meta->isOptional && $value instanceof Optional) {
            return $value;
        }

        try {
            if ($meta->pipes !== []) {
                $value = PipelineRunner::runOnValue($value, $meta->phpName, $meta->pipes);
            }

            if ($meta->caster !== null) {
                return $meta->caster->get($value);
            }

            if ($meta->dataCollectionClass !== null) {
                if ($value === null) {
                    return $meta->allowsNull ? null : new TypedDataCollection;
                }

                return is_iterable($value)
                    ? $meta->dataCollectionClass::collection($value)
                    : throw new \InvalidArgumentException('A data collection expects an array, got '.get_debug_type($value).'.');
            }

            if ($meta->nestedDataClass !== null && $value !== null) {
                return $value instanceof $meta->nestedDataClass || $meta->acceptsAsScalar($value) ? $value : $meta->nestedDataClass::from($value);
            }

            if ($meta->enumClass !== null && $value !== null && ! ($value instanceof UnitEnum)) {
                return self::castEnum($meta, $value);
            }

            return $meta->scalarType === null || ($value === null && $meta->allowsNull)
                ? $value
                : ScalarCoercion::coerce($value, $meta->scalarType, (string) $meta->inputNames[0]);
        } catch (DataHydrationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw DataHydrationException::invalidValue((string) $meta->inputNames[0], $e);
        }
    }

    public static function castSensitive(ParameterMeta $meta, #[\SensitiveParameter] mixed $value, string $class): mixed
    {
        try {
            return self::cast($meta, $value);
        } catch (\Throwable $e) {
            ConfigurationErrors::rethrowRedacted($e, $class, (string) $meta->inputNames[0]);

            throw DataHydrationException::invalidSensitiveValue($class, (string) $meta->inputNames[0]);
        }
    }

    /**
     * A nullable or defaulted #[Flatten] property has no key of its own: it
     * is absent when the input holds none of the nested class's keys.
     *
     * @param  array<mixed>  $data
     */
    public static function flattenAbsent(ParameterMeta $meta, #[\SensitiveParameter] array $data): bool
    {
        return array_intersect_key($data, self::$flattenKeys[$meta->nestedDataClass] ??= self::inputKeys((string) $meta->nestedDataClass)) === [];
    }

    /** @return array<string|int, true> */
    private static function inputKeys(string $class): array
    {
        $meta = MetadataRegistry::get($class);
        $keys = $meta->discriminatorField !== null ? [$meta->discriminatorField => true] : [];

        foreach ($meta->parameters as $param) {
            $keys += match (true) {
                OutputOnlyParameter::is($param) => [],
                $param->flatten => self::inputKeys((string) $param->nestedDataClass),
                default => array_fill_keys($param->inputNames, true),
            };
        }

        return $keys;
    }

    private static function castEnum(ParameterMeta $meta, #[\SensitiveParameter] mixed $value): mixed
    {
        $enum = null;

        if (is_subclass_of($meta->enumClass, BackedEnum::class)) {
            $enum = ScalarCoercion::toBackedCase($meta->enumClass, $value);
        } elseif (is_string($value)) {
            // Pure (non-backed) enums have no tryFrom(); match by case name
            foreach ($meta->enumClass::cases() as $case) {
                if ($case->name === $value) {
                    $enum = $case;
                    break;
                }
            }
        }

        if ($enum === null && $meta->acceptsAsScalar($value)) {
            return $value;
        }

        if ($enum !== null || $meta->unknownEnumAsNull || ($meta->allowsNull && MetadataRegistry::unknownEnumAsNull())) {
            return $enum;
        }

        throw DataHydrationException::invalidEnumValue($meta->enumClass, (string) $meta->inputNames[0], $value);
    }
}
