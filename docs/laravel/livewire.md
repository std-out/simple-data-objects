# Livewire Integration

The `WireableData` trait lets a data object be used as a public Livewire component property. It is **optional and fully decoupled** — this package has no dependency on `livewire/livewire`, and using `WireableData` does not pull one in.

## Setup

```php
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Concerns\WireableData;

class OrderData extends BaseData implements \Livewire\Wireable
{
    use WireableData;

    public function __construct(
        public readonly int $id,
        public readonly string $status,
    ) {}
}
```

Two things are required, and both are your responsibility, not the trait's:

1. **`implements \Livewire\Wireable`** — Livewire checks `$value instanceof Wireable` to decide whether to call `toLivewire()`/`fromLivewire()`. The trait only supplies the two methods; PHP traits cannot declare that a class implements an interface.
2. **`livewire/livewire` installed** — needed for the `\Livewire\Wireable` interface to exist at all. This package does not require it; add it to your own application.

## How it works

`WireableData` adds exactly two methods, both delegating to the round trip you already have:

```php
public function toLivewire(): array
{
    return $this->toArray();
}

public static function fromLivewire(mixed $value): static
{
    return static::from($value);
}
```

Every property flows through the same casts as `toArray()`/`from()` — an `EnumCast`, `DateTimeCast`, or custom cast round-trips through a Livewire request exactly as it would through `toJson()`/`from()`.

```php
class Counter extends Component
{
    public OrderData $order; // hydrated/dehydrated automatically each request

    public function mount(OrderData $order): void
    {
        $this->order = $order;
    }
}
```

## Sensitive Fields

Livewire sends the result of `toLivewire()` to the browser as part of the component snapshot. The snapshot is signed, not encrypted, so anyone can read it. A class that uses `WireableData` (directly or through a parent) and has a [`#[Sensitive]`](../attributes/sensitive.md) field must also mark that field [`#[Hidden]`](../attributes/hidden.md); otherwise it throws `InvalidArgumentException` when its metadata is built:

```php
class CardData extends BaseData implements \Livewire\Wireable
{
    use HasSensitiveFields;
    use WireableData;

    public function __construct(
        public readonly string $holder,
        #[Sensitive, Hidden]
        public readonly ?string $pan = null,
    ) {}
}
```

A hidden field is not in the snapshot, so it does not survive the round trip: give it a default or make it nullable, and load the value on the server when you need it. `#[Hidden(except: [...])]` counts as hidden, because `toLivewire()` passes no context.

Only the class's own fields are checked. A nested data object is written to the snapshot with its own `toArray()`, so hide its sensitive fields as well.

## Combining with Laravel Integration

`WireableData` and [`HasLaravelIntegration`](./index.md) are independent traits — use either, both, or neither on a given class:

```php
class OrderData extends BaseData implements \Livewire\Wireable
{
    use HasLaravelIntegration;
    use WireableData;
}
```
