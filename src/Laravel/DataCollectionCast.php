<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Laravel;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\Equivalence;
use StdOut\SimpleDataObjects\Support\ValueNormalizer;
use StdOut\SimpleDataObjects\TypedDataCollection;

/**
 * @implements CastsAttributes<TypedDataCollection<BaseData>, TypedDataCollection<BaseData>|iterable<mixed>|string>
 */
final class DataCollectionCast implements CastsAttributes
{
    /** @param class-string<BaseData> $dataClass */
    public function __construct(
        private readonly string $dataClass,
        private readonly ?string $context = null,
    ) {}

    /** @return TypedDataCollection<BaseData>|null */
    public function get(Model $model, string $key, #[\SensitiveParameter] mixed $value, #[\SensitiveParameter] array $attributes): ?TypedDataCollection
    {
        if ($value === null) {
            return null;
        }

        $items = $value;

        if (is_string($items)) {
            $decoded = json_decode($items, true, 32, JSON_BIGINT_AS_STRING);

            if (! is_array($decoded)) {
                throw DataHydrationException::invalidJson($this->dataClass);
            }

            $items = $decoded;
        }

        return $this->dataClass::collection($items);
    }

    public function set(Model $model, string $key, #[\SensitiveParameter] mixed $value, #[\SensitiveParameter] array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $collection = $value instanceof TypedDataCollection ? $value : $this->dataClass::collection($value);

        return $this->context === null
            ? $collection->toJson(JSON_THROW_ON_ERROR)
            : json_encode(ValueNormalizer::normalize($collection, $this->context), JSON_THROW_ON_ERROR);
    }

    /** See DataObjectCast::compare() for why this exists. */
    public function compare(Model $model, string $key, #[\SensitiveParameter] mixed $firstValue, #[\SensitiveParameter] mixed $secondValue): bool
    {
        if ($firstValue === $secondValue) {
            return true;
        }

        if ($firstValue === null || $secondValue === null) {
            return false;
        }

        $first = $this->get($model, $key, $firstValue, []);
        $second = $this->get($model, $key, $secondValue, []);

        $encryptions = EncryptedCast::$encryptions;

        $a = ValueNormalizer::normalize($first, $this->context);
        $b = ValueNormalizer::normalize($second, $this->context);

        return $a === $b
            || (EncryptedCast::$encryptions === $encryptions
                ? Equivalence::between($a, $b)
                : Equivalence::between(ValueNormalizer::normalizeComparable($first, $this->context), ValueNormalizer::normalizeComparable($second, $this->context)));
    }
}
