# IntegerCast & FloatCast

Cast string or numeric input to PHP `int` or `float`. Useful when consuming form data or query parameters where numbers arrive as strings.

## IntegerCast

```php
use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Casts\IntegerCast;

class PaginationData extends BaseData
{
    public function __construct(
        #[Cast(new IntegerCast)]
        public readonly int $page,

        #[Cast(new IntegerCast)]
        public readonly int $perPage,
    ) {}
}

$pagination = PaginationData::from(['page' => '2', 'perPage' => '25']);

$pagination->page;    // 2 (int)
$pagination->perPage; // 25 (int)
```

## FloatCast

```php
use StdOut\SimpleDataObjects\Casts\FloatCast;

class PriceData extends BaseData
{
    public function __construct(
        #[Cast(new FloatCast)]
        public readonly float $amount,
    ) {}
}

PriceData::from(['amount' => '9.99'])->amount; // 9.99 (float)
```

### INF and NAN

`json_decode('1e400')` yields `INF`, which `toJson()` cannot encode. `FloatCast` rejects `INF`, `-INF` and `NAN` at hydration with `InvalidArgumentException` (`tryFrom()` returns `null`). A `float` property without a cast rejects them too. Pass `finite: false` to let them through:

```php
#[Cast(new FloatCast(finite: false))]
public readonly float $ratio,
```

Before 3.0 the default was `finite: false`.

## Accepted Values

Both casts convert without loss, by the same rules as an `int` / `float` property without a cast, and reject anything else with `InvalidArgumentException`:

| Input | `IntegerCast` | `FloatCast` |
|---|---|---|
| `'42'`, `42` | `42` | `42.0` |
| `12.0` | `12` | `12.0` |
| `12.9` | rejected | `12.9` |
| `'1e3'` | rejected | `1000.0` |
| `'abc'`, `'1,5'`, `true` | rejected | rejected |
| `'99999999999999999999'`, `1e20` | rejected (overflows `int`) | `1.0E+20` |

## Null Handling

Both casts return `null` for `null` input.

## Serialization

`set()` returns the value as-is (`int` / `float`). Serialized to JSON numbers.

## Note

You generally don't need these casts when your PHP property is already typed `int` / `float` and the input values are already numeric — PHP's type coercion handles it. Use these casts when you want **explicit** control or when the input is a string from a query parameter / form field.
