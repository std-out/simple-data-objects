# Immutable Copies — with()

`with()` returns a new instance with the specified fields overridden. The original object is **never mutated** — all properties are `readonly`.

## Basic Usage

Use named arguments to specify which fields to override:

```php
$original = UserData::from([
    'name'  => 'Alice',
    'email' => 'alice@example.com',
]);

$updated = $original->with(email: 'alice@new.com');

$original->email; // 'alice@example.com' — unchanged
$updated->email;  // 'alice@new.com'
$updated->name;   // 'Alice' — preserved
```

## Multiple Fields

```php
$updated = $user->with(
    name:  'Bob',
    email: 'bob@example.com',
    phone: '+380991234567',
);
```

## Chaining

```php
$result = $user
    ->with(name: 'Bob')
    ->with(email: 'bob@example.com')
    ->with(phone: '123');
```

## Casts Apply to Overrides

When overriding a field that has a `#[Cast]`, the cast is applied to the new value exactly as in `from()`:

```php
$event = EventData::from(['name' => 'Conf', 'startsAt' => '2024-01-01']);

$updated = $event->with(startsAt: '2025-06-15');

$updated->startsAt; // DateTime('2025-06-15') — cast applied
```

If you pass an already-cast value, it is used directly:

```php
$dt = new DateTime('2025-06-15');
$updated = $event->with(startsAt: $dt);
$updated->startsAt === $dt; // true
```

## Unknown Properties Throw

A typo in an override name is reported instead of being silently ignored:

```php
$user->with(emial: 'bob@example.com');
// throws InvalidArgumentException: Unknown property [emial] for App\Data\UserData::with().
```

A value the object doesn't hold must be passed: a [constructor parameter without a property](./hydration.md#constructor-parameters-without-a-property), or a property with only a `set` hook. `with()` throws `InvalidArgumentException` when it is missing. A class with a [variadic constructor parameter](./hydration.md#supported-classes) cannot be copied at all.

## Pattern: Copy-on-Write

`with()` is ideal for "update state" patterns without mutable setters:

```php
function applyPromotion(OrderData $order, float $discount): OrderData
{
    return $order->with(
        totalPrice: $order->totalPrice * (1 - $discount),
        hasPromotion: true,
    );
}
```

## How it Works

`with()` reads the current object's properties, whatever their visibility, applies overrides through the same `ValueCaster` pipeline used by `from()`, and constructs a new instance via the constructor. No reflection at call time — metadata is already cached.

For [constructor-less and hybrid DTOs](./hydration.md#constructor-less-dtos), fields without a constructor parameter are assigned directly onto the new instance instead — including `readonly` ones, since each `with()` call produces a fresh instance to initialize.
