# #[TransformKeys]

Derives every input and output key of a class from its PHP property name with a named case strategy, so the PHP side keeps its own naming while the array/JSON side uses another.

## Syntax

```php
use StdOut\SimpleDataObjects\Attributes\TransformKeys;

#[TransformKeys(TransformKeys::SNAKE_CASE)] // or CAMEL_CASE, STUDLY_CASE, KEBAB_CASE
class MyData extends BaseData { ... }
```

The short names `'snake'`, `'camel'`, `'studly'` and `'kebab'` are accepted too.

## Strategies

The strategy names the case of the keys outside PHP:

| Strategy | PHP property | Input and output key |
|---|---|---|
| `SNAKE_CASE` / `'snake'` | `firstName` | `first_name` |
| `CAMEL_CASE` / `'camel'` | `first_name` | `firstName` |
| `STUDLY_CASE` / `'studly'` | `first_name` | `FirstName` |
| `KEBAB_CASE` / `'kebab'` | `firstName` | `first-name` |

## Example: snake_case API, camelCase properties

```php
#[TransformKeys(TransformKeys::SNAKE_CASE)]
class EventData extends BaseData
{
    public function __construct(
        public readonly string $eventName,
        public readonly string $startDate,
        public readonly int    $ticketCount,
    ) {}
}

$data = EventData::from([
    'event_name'   => 'PHP Conf',
    'start_date'   => '2025-06-15',
    'ticket_count' => 500,
]);

$data->eventName;   // 'PHP Conf'
$data->startDate;   // '2025-06-15'
```

### Serialization mirrors the transform

```php
$data->toArray();
// [
//   'event_name'   => 'PHP Conf',
//   'start_date'   => '2025-06-15',
//   'ticket_count' => 500,
// ]
```

## Interaction with #[MapPropertyName]

`#[MapPropertyName]` on individual parameters takes precedence over `#[TransformKeys]`. Use `#[MapPropertyName]` to override specific keys when most keys follow the class-level transform.

`#[MapInputName]`/`#[MapOutputName]` interact the same way per direction: an explicit `#[MapInputName]` replaces the transformed name for hydration, and an explicit `#[MapOutputName]` replaces it for serialization; whichever side is left unset still falls back to the class-level transform.

A [`#[Computed]`](./computed.md) method's default key goes through the same transform, unless overridden with `#[Computed('explicit_key')]`.
