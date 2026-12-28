<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Support;

/** @internal */
final class VariadicConstructor
{
    private const string MARKER = '...';

    public static function marker(ParameterMeta $param): ParameterMeta
    {
        return ParameterMeta::__set_state([
            'phpName' => self::MARKER.$param->phpName,
            'nestedDataClass' => null,
            'dataCollectionClass' => null,
            'isHidden' => true,
            'hiddenExcept' => [],
            'flatten' => false,
            'caster' => null,
            'pipes' => [],
            'whenLoadedRelation' => null,
            'nestedRules' => [],
        ] + get_object_vars($param));
    }

    public static function output(ParameterMeta $param, ParameterMeta $property): ParameterMeta
    {
        return ParameterMeta::__set_state(OutputOnlyParameter::state($param->outputName) + [
            'allowsNull' => $property->allowsNull,
            'nestedDataClass' => $property->nestedDataClass,
            'enumClass' => $property->enumClass,
            'dataCollectionClass' => $param->dataCollectionClass ?? ($property->phpType === 'array' ? $param->nestedDataClass : null),
            'flatten' => false,
            'isOptional' => $property->isOptional,
            'phpType' => $property->phpType,
            'scalarType' => $property->scalarType,
            'unionScalars' => $property->unionScalars,
        ] + get_object_vars($param));
    }

    public static function isMarker(string $name): bool
    {
        return str_starts_with($name, self::MARKER);
    }

    public static function rejectingHydrator(string $class, ClassMeta $meta): ?string
    {
        if ($meta->parameters === [] || ! self::isMarker($meta->parameters[0]->phpName)) {
            return null;
        }

        return "static function (#[\\SensitiveParameter] array \$d): never {\n"
            .'    throw \\'.self::class."::error(\\{$class}::class);\n"
            .'}';
    }

    public static function error(string $class): \Throwable
    {
        return ConfigurationErrors::mark(new \InvalidArgumentException(
            "{$class}: variadic constructor parameters cannot be hydrated — declare an array parameter instead, or create the object with new.",
        ));
    }
}
