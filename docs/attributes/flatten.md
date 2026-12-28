# #[Flatten]

Inlines the fields of a nested DTO into the parent's `toArray()` output and reads them from the flat input during hydration.

## Syntax

```php
use StdOut\SimpleDataObjects\Attributes\Flatten;

#[Flatten]
public readonly SomeData $nestedDto,
```

The property **must** be typed as a `BaseData` subclass.

## Example

```php
class AddressData extends BaseData
{
    public function __construct(
        public readonly string $street,
        public readonly string $city,
        public readonly string $country,
    ) {}
}

class CustomerData extends BaseData
{
    public function __construct(
        public readonly string $name,
        #[Flatten]
        public readonly AddressData $address,
    ) {}
}
```

### Hydration (flat input → nested object)

```php
$customer = CustomerData::from([
    'name'    => 'Alice',
    'street'  => '123 Main St',  // read by AddressData
    'city'    => 'Kyiv',
    'country' => 'UA',
]);

$customer->address->city; // 'Kyiv'
```

### Serialization (nested object → flat output)

```php
$customer->toArray();
// [
//   'name'    => 'Alice',
//   'street'  => '123 Main St',
//   'city'    => 'Kyiv',
//   'country' => 'UA',
// ]
```

No `address` key appears in the output — fields are merged into the parent level.

## Nullable or Defaulted

A flattened property has no key of its own, so a `null` value writes nothing to the output, and on input the property is absent when none of the nested class's keys are present:

```php
#[Flatten]
public readonly ?AddressData $address = null,

$customer = CustomerData::from(['name' => 'Alice']); // address: null
$customer->toArray();                               // ['name' => 'Alice']
```

An absent defaulted property takes its default; an absent nullable one without a default becomes `null`. Once any nested key is present, the nested class is hydrated and reports its own missing fields.

## Pipes

A [`#[Pipe]`](./pipe.md) on a flattened property receives the whole parent input and passes on what the nested class is hydrated from, in `from()`, `fromLazy()`, `fromResult()` and `fromValidatedResult()` alike.

## Validation

The nested class's [rules](../features/validation.md) apply to the same keys hydration reads, including the rules of its own nested data classes and collections. A field sent under an input alias is validated and reported under the alias that was sent:

```php
// AddressData: #[MapInputName('city', 'town')] #[Rules(['required', 'min:2'])] string $city
CustomerData::fromValidated(['name' => 'Alice', 'town' => 'K']);
// ValidationException: 'town'
```

The rules of a nullable or defaulted flattened property apply when hydration would build the nested object: when the input holds at least one of the nested class's keys. Without any of them the property takes `null` or its default, and none of its rules run:

```php
// #[Flatten] ?AddressData $address = null
CustomerData::validate(['name' => 'Alice']);                   // passes, address: null
CustomerData::validate(['name' => 'Alice', 'street' => 'Main']); // ValidationException: 'city'
```

A key that the parent also reads must satisfy the rules of both classes.

## Constraints

Cannot combine `#[Flatten]` with `#[Cast]` or `#[DataCollection]` on the same parameter. The nested class must extend `BaseData`.

## Conflict Detection

If two flattened DTOs (or a flattened DTO and a parent field) declare the same property name, the last writer wins during hydration. Design your DTOs to avoid key collisions.
