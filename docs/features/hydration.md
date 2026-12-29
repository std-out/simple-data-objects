# Hydration

Hydration converts raw input into a typed DTO instance. The primary factory method is `from()` — a **universal factory**: give it whatever you have, and it works out how to hydrate from it.

## Input Formats

### Array

```php
UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
```

### Eloquent model / any Arrayable

```php
UserData::from($eloquentModel);   // uses $model->toArray()
UserData::from(collect([...]));   // Laravel Collection
```

### stdClass

```php
UserData::from((object) ['name' => 'Alice', 'email' => 'alice@example.com']);
```

### JsonSerializable

```php
UserData::from($someJsonSerializableObject);
```

### Any Traversable

Generators, iterators — anything `foreach`-able that yields key/value pairs:

```php
UserData::from($generatorYieldingFields);
```

### JSON String

```php
UserData::from('{"name":"Alice","email":"alice@example.com"}');
UserData::fromJson('{"name":"Alice"}'); // explicit variant, same behavior
```

JSON depth is limited to **32 levels** to prevent stack exhaustion on adversarial input. A string that isn't a JSON object throws `DataHydrationException`.

An integer that doesn't fit into a PHP `int` is decoded as a string (`JSON_BIGINT_AS_STRING`), so no digit is lost:

```php
PaymentData::from('{"reference":12345678901234567890}')->reference; // '12345678901234567890'
```

A `string` property keeps every digit, a `float` property converts the value, an `int` property rejects it with `DataHydrationException`, and a `mixed` property receives the string.

### Plain object

Any other object hydrates from its **public properties**:

```php
$row = new ReportRow(); // public $name, public $email
UserData::from($row);
```

### An existing instance

Passing an instance of the same class returns it **as-is** — instances are immutable, so no copy is needed:

```php
UserData::from($user) === $user; // true
```

## Safe Factory — tryFrom()

Returns `null` instead of throwing when the input cannot be hydrated: a required field is missing, a cast fails, or the constructor rejects a value:

```php
$user = UserData::tryFrom($request->all()); // ?UserData

if ($user === null) {
    return response()->json(['error' => 'Invalid data'], 422);
}
```

::: tip
Use `tryFrom()` when you want to handle bad input gracefully. Use `from()` for trusted internal data.
:::

An error in the data class itself, such as attributes that cannot be combined, a missing `#[DataCollection]` class or an abstract class without `#[Discriminator]`, is not an input problem: `tryFrom()` throws it, as `from()` does. The same holds for a nested class, also behind a `#[Sensitive]` property.

`tryFrom()` tells you *that* hydration failed, but not *why* — it discards the reason and stops at the first bad field. When you need every problem at once (with a field name attached to each), use [`fromResult()`](./error-accumulation.md) instead.

## Nested DTOs

Type-hint a property as another `BaseData` subclass and it is hydrated automatically:

```php
class OrderData extends BaseData
{
    public function __construct(
        public readonly string   $id,
        public readonly UserData $customer,
    ) {}
}

$order = OrderData::from([
    'id'       => 'ORD-1',
    'customer' => ['name' => 'Alice', 'email' => 'alice@example.com'],
]);

$order->customer->name; // 'Alice'
```

Nested DTOs can be nested further — any depth is supported.

## Enums

`BackedEnum` values are cast from their backing scalar automatically. A scalar of the other type is converted without loss first, the same way a scalar property reads it: `'2'` finds the case backed by `2`, and `404` the case backed by `'404'`. Pure (non-backed) `UnitEnum` values are matched by **case name**:

```php
enum Status: string
{
    case Active   = 'active';
    case Inactive = 'inactive';
}

enum Priority // no backing type
{
    case Low;
    case High;
}

class OrderData extends BaseData
{
    public function __construct(
        public readonly Status $status,      // from 'active'
        public readonly Priority $priority,  // from 'High' (case name)
    ) {}
}

$order = OrderData::from(['status' => 'active', 'priority' => 'High']);
$order->status;   // Status::Active
$order->priority; // Priority::High
```

Already-instantiated enum values pass through unchanged.

### Invalid Enum Values

A non-null value that matches no case throws a `DataHydrationException` with the field name, whether the parameter is required or nullable. `null` on a nullable parameter stays `null`:

```php
OrderData::from(['status' => 'bogus', 'priority' => 'High']);
// throws DataHydrationException: Invalid value 'bogus' for field 'status'; expected a case of Status.
```

For a fallback value instead of an exception, use [`EnumCast`](../casts/enum.md). `#[Cast(new EnumCast(Status::class))]` on a `?Status` property turns unknown values into `null`, as 2.x did without a cast.

To turn unknown values into `null` on every nullable enum property of a class, put [`#[UnknownEnumAsNull]`](../attributes/unknown-enum-as-null.md) on the class (or on a shared base class). To do it for every class, set `'unknown_enum' => 'null'` in the config, or call `MetadataRegistry::setUnknownEnum('null')` without Laravel. Non-nullable enum properties keep throwing either way.

## Lazy Hydration

`fromLazy()` returns a native PHP 8.4 **lazy ghost**: a real instance of your class whose hydration runs only when a property is first read. When a request creates many DTOs but only touches some of them, the untouched ones cost almost nothing:

```php
$user = UserData::fromLazy($row);   // no hydration happened yet

$user->name;                        // ← hydrates here, once
$user instanceof UserData;          // true — a real instance, not a proxy
```

Everything is transparent after the first access — casts, pipes, `toArray()`, `equals()` behave exactly as with `from()`. Two things to keep in mind:

- **An instance of the class is returned as it is**, as `from()`, `fromValidated()` and both `*Result()` methods do, never re-read through `toArray()`.
- **Validation of input is deferred too**: invalid data throws `DataHydrationException` at the first property access, not at `fromLazy()`. Use `from()` when you want failures at the construction site.
- **The win depends on how expensive hydration is.** Measured with 10% of objects actually read: ~3× faster for a cast-heavy DTO (`json_decode`, trims, rounding), ~6× for a DTO holding a collection of 20 nested DTOs — but for a tiny flat DTO plain `from()` is already so cheap that creating the ghost costs about the same as hydrating it. Rule of thumb: reach for `fromLazy()` when DTOs carry casts, nested objects, or collections *and* not every instance is consumed.

## Optional Fields

Fields with default values or nullable type are optional:

```php
class UserData extends BaseData
{
    public function __construct(
        public readonly string  $name,
        public readonly string  $email,
        public readonly ?string $phone = null,    // optional — defaults to null
        public readonly int     $age   = 0,       // optional — defaults to 0
    ) {}
}

UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
// phone = null, age = 0
```

## Scalar Types

A property typed `int`, `float`, `string` or `bool` (nullable or not) without a cast takes a value of another scalar type only when it converts without loss:

```php
ProductData::from(['quantity' => '3']);   // 3
ProductData::from(['quantity' => 3.0]);   // 3
ProductData::from(['quantity' => '3.5']); // DataHydrationException:
// Invalid value for field 'quantity': Cannot convert string to int without loss.
```

| Type | Accepted | Rejected |
|---|---|---|
| `int` | int, a float with no fraction, a string of digits with an optional `-` within range | `"1.9"`, `1.9`, `true`, `"abc"` |
| `float` | int, a finite float, a finite numeric string | `INF`, `NAN`, `"1e999"`, `true`, `"abc"` |
| `string` | string, int, float, `Stringable` | `true`, arrays, other objects |
| `bool` | bool, and `"1"`, `"0"`, `"true"`, `"false"`, `"on"`, `"off"`, `"yes"`, `"no"`, `""`, `1`, `0` | `"maybe"`, `2` |

Values of the declared type pass straight to the constructor; conversion runs only when PHP rejects one. Union types (`int|string`) are checked by PHP in strict mode and not converted.

A union of a data class or enum with scalar members (`UserData|int`, `Status|string`) keeps a value that a scalar member already accepts, as the constructor would: `42` stays `42` instead of being hydrated into `UserData`. Arrays and objects are still hydrated into the class, and an enum union first tries the enum's cases, so `'active'` becomes `Status::Active` and `'archived'` stays a string.

`INF` (which `json_decode('1e400')` yields) and `NAN` are rejected, because `toJson()` cannot encode them. Put [`FloatCast(finite: false)`](../casts/numeric.md#inf-and-nan) on a property that must accept them. The check covers a property typed `float` or `?float`; a union such as `int|float` is left to PHP.

For any other conversion, use a [cast](../attributes/cast.md) such as `IntegerCast` or `BooleanCast`.

## Missing Required Fields

If a required field (non-nullable, no default) is missing, `DataHydrationException` is thrown:

```php
UserData::from(['name' => 'Alice']); // throws — 'email' is required
```

## Values a Cast Cannot Handle

When a [cast](../attributes/cast.md), a property pipe, a nested data class or a `#[DataCollection]` fails on a field's value, `from()` throws `DataHydrationException` naming the field, with the original exception as `getPrevious()`. Built-in casts check the input type first, so a value of the wrong type never raises a PHP warning:

```php
OrderData::from(['id' => ['x']]);
// DataHydrationException: Invalid value for field 'id': UuidCast expects a string, got array.
```

Errors that are already a `DataHydrationException` (from a nested data class, for example) are thrown unchanged. `tryFrom()` returns `null` and `fromResult()` reports the same message under the field's key.

## Constructor-less DTOs

A constructor isn't required. Plain typed property declarations work the same way — hydrated via direct assignment instead of constructor injection:

```php
class SettingsData extends BaseData
{
    public string $theme = 'light';   // optional — has a default
    public ?string $locale = null;    // optional — nullable
    public readonly string $userId;   // required — no default, not nullable
}

$settings = SettingsData::from(['userId' => 'u_123', 'theme' => 'dark']);

$settings->theme;    // 'dark'
$settings->locale;   // null
$settings->userId;   // 'u_123'
```

The same rules apply as for constructor parameters: a property with no default and a non-nullable type is required and throws `DataHydrationException` when missing; `readonly` properties are supported (including via `with()` and `fromLazy()`); and the full attribute set — `#[Cast]`, `#[DataCollection]`, `#[Flatten]`, `#[Hidden]`, `#[IgnoreIfNull]`, `#[MapPropertyName]`, `#[MapInputName]`, `#[MapOutputName]`, `#[Pipe]`, `#[Rules]` — works identically on a property as it does on a constructor parameter.

Properties with a restricted setter (`public private(set)`, `public protected(set)`), `readonly` or not, are hydrated too, also when a parent class declares them.

Only **public, non-static, typed** properties are picked up. Static properties, `private`/`protected` properties, and untyped properties (`public $x;`) are ignored — declare them normally for internal bookkeeping without affecting hydration or `toArray()`.

## Property Hooks

PHP 8.4 property hooks work on properties declared outside the constructor:

| Property | Hydrated | In `toArray()`, JSON Schema, TypeScript |
|---|---|---|
| virtual, only a `get` hook | no | yes |
| virtual, only a `set` hook | yes, through the hook | no |
| virtual, both hooks | yes, through the hook | yes |
| backed, any hooks | yes, through the hook if it has a `set` one | yes |

```php
class PersonData extends BaseData
{
    public string $fullName {
        get => "{$this->first} {$this->last}";
    }

    public function __construct(
        public readonly string $first,
        public readonly string $last,
    ) {}
}

PersonData::from(['first' => 'Ada', 'last' => 'Lovelace'])->toArray();
// ['first' => 'Ada', 'last' => 'Lovelace', 'fullName' => 'Ada Lovelace']
```

A property with only a `get` hook behaves like a [`#[Computed]`](../attributes/computed.md) method: its key in the input is ignored, also under `#[RejectUnknownKeys]`, so `from($dto->toArray())` works. Output attributes such as `#[Hidden]`, `#[MapOutputName]` and `#[Cast]` apply to it, and unlike `#[Computed]` it keeps its type in JSON Schema and TypeScript.

## Constructor Parameters Without a Property

A constructor parameter that is not promoted and has no property of the same name is input only. It is hydrated, validated and cast like any other, but the object doesn't hold its value, so it is absent from `toArray()`, `equals()`, `diff()`, JSON Schema and TypeScript:

```php
class ArticleData extends BaseData
{
    private readonly string $slug;

    public function __construct(string $title, public readonly int $views = 0)
    {
        $this->slug = strtolower($title);
    }
}

$article = ArticleData::from(['title' => 'Hello', 'views' => 3]);

$article->toArray();                      // ['views' => 3]
$article->with(title: 'Bye', views: 4);   // pass it: the copy cannot read it back
$article->with(views: 4);                 // InvalidArgumentException
```

## Supported Classes

A `protected` or `private` constructor is called too, so a class can keep `new` to itself and still be hydrated.

A class with a variadic constructor parameter (`string ...$tags`) can only be created with `new`:

```php
class TagsData extends BaseData
{
    public readonly array $tags;

    public function __construct(string ...$tags)
    {
        $this->tags = $tags;
    }
}

new TagsData('a', 'b')->toArray();       // ['tags' => ['a', 'b']]
TagsData::from(['tags' => ['a', 'b']]);  // InvalidArgumentException
```

- `toArray()`, `toJson()`, `equals()`, `diff()`, JSON Schema and TypeScript work. The parameter is written when the class has a property of the same name, and described by the type of that property; otherwise it is absent, like any other [parameter without a property](#constructor-parameters-without-a-property).
- Every factory method and `with()` throw `InvalidArgumentException` naming the class. Input that cannot be read (malformed JSON) or that fails validation in `fromValidated()` is still reported first. `tryFrom()` and `fromResult()` throw it too, because it is an error in the class; `fromLazy()` throws it on first property access. Inside another data class it is reported under the field, like any other error of a nested object.
- An instance that is already built is accepted wherever one is, as in `from($instance)` or a nested value.

To hydrate such a class, declare an array parameter instead.

An anonymous class is not supported at all: it throws `InvalidArgumentException` when it is first used.

## Hybrid DTOs

A class can mix both styles: a constructor for some fields, plain properties for others. Both are hydrated together in one `from()` call:

```php
class OrderData extends BaseData
{
    public function __construct(
        public readonly string $id,
        public readonly string $status = 'pending',
    ) {}

    // Extra fields, outside the constructor — hydrated the same way
    public ?string $internalNote = null;
    public readonly string $trackingId;
}

$order = OrderData::from([
    'id'         => 'ORD-1',
    'trackingId' => 'TRK-9',
]);

$order->status;      // 'pending' — constructor default
$order->trackingId;  // 'TRK-9'   — extra property, required (no default)
```

This is useful for adding fields to an existing constructor-based DTO without touching the constructor's signature (and its call sites). There's no functional difference between a field declared in the constructor and one declared as a plain property — pick whichever reads more naturally for a given class.
