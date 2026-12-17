# #[UnknownEnumAsNull]

Hydrates `null` instead of throwing when a nullable enum property receives a value that matches none of its cases. It's meant for payloads you don't control, such as webhooks or third-party APIs, where the sender can add a new status at any time and one unknown value shouldn't fail the whole request.

By default, a non-null value that matches no case throws a `DataHydrationException` (see [Invalid Enum Values](../features/hydration.md#invalid-enum-values)). That default stays. This attribute, or the global `unknown_enum` setting below, opts in to the lenient behaviour.

## Syntax

```php
use StdOut\SimpleDataObjects\Attributes\UnknownEnumAsNull;

enum PaymentStatus: string
{
    case Pending  = 'pending';
    case Captured = 'captured';
}

#[UnknownEnumAsNull]
class PaymentData extends BaseData
{
    public function __construct(
        public readonly string $id,
        public readonly ?PaymentStatus $status,
    ) {}
}
```

```php
PaymentData::from(['id' => 'pay_1', 'status' => 'captured'])->status;      // PaymentStatus::Captured
PaymentData::from(['id' => 'pay_1', 'status' => 'partially_refunded'])->status; // null
PaymentData::from(['id' => 'pay_1', 'status' => null])->status;            // null
```

## Inherited by subclasses

The attribute is read from the class and all its parents, so one intermediate base class can cover every DTO that maps an external API:

```php
#[UnknownEnumAsNull]
abstract class ExternalApiData extends BaseData {}

class OrderWebhookData extends ExternalApiData
{
    public function __construct(
        public readonly string $orderId,
        public readonly ?OrderStatus $status,
    ) {}
}
```

## Globally, for every class

To make it the default for the whole application, set `unknown_enum` in `config/simple-data-objects.php`:

```php
'unknown_enum' => 'null', // 'throw' (default) or 'null'
```

Without Laravel, set it once at bootstrap, next to `MetadataRegistry::setStoragePath()`:

```php
use StdOut\SimpleDataObjects\Support\MetadataRegistry;

MetadataRegistry::setUnknownEnum('null');
```

Any value other than `'throw'` or `'null'` throws an `InvalidArgumentException`. The class attribute wins over the global setting: a class marked `#[UnknownEnumAsNull]` hydrates `null` even when the global setting is `'throw'`.

## What is affected

Both switches behave the same way:

| Property | Input | Result |
|---|---|---|
| `?Status` | a known value or case | the case |
| `?Status` | `null` | `null` |
| `?Status` | an unknown value | `null` |
| `Status\|string\|null` | an unknown string | the string, as the union accepts it |
| `Status` (non-nullable) | an unknown value | throws `DataHydrationException` |
| any, with `#[Cast(...)]` | anything | whatever the cast returns |

- Backed enums (matched by value) and pure enums (matched by case name) are both covered.
- An explicit [`#[Cast]`](./cast.md) on the property, such as [`EnumCast`](../casts/enum.md) with a `default`, always takes precedence.
- The switch applies to `from()`, `tryFrom()`, `fromResult()`, `with()`, `fromLazy()`, `fromValidated()` and `fromValidatedResult()`.
- Nested data classes and `#[DataCollection]` items follow their **own** class's attribute (plus the global setting), not the parent's. A lenient parent doesn't make its nested classes lenient, and a strict parent doesn't stop a lenient nested class from hydrating `null`.

## Validation rules still apply

The switch changes hydration, not validation. If the property has an enum rule, either explicit via [`#[Rules]`](./rules.md) or inferred by [`#[InferRules]`](./infer-rules.md) (`Rule::enum()`), `fromValidated()` rejects an unknown value before hydration runs. Leave the enum rule off the properties you want to be lenient.

## Cache

The global setting is read when an unknown value is met, not compiled into the cached hydrators. Changing it takes effect without `sdo:clear`, including for classes whose compiled hydrators are already persisted by [`sdo:warm`](../features/cache.md). As with any config value, long-running workers pick it up on their next reload.

The attribute is class metadata: adding or removing it is a DTO change, so [re-warm the cache on deploy](../features/cache.md#deploying-a-change) as for any other attribute.
