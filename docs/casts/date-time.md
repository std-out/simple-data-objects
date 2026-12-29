# DateTimeCast / DateTimeImmutableCast

Parse date/time strings into `DateTime` or `DateTimeImmutable` objects during hydration; format them back to strings during serialization.

## Usage

```php
use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Casts\DateTimeCast;
use StdOut\SimpleDataObjects\Casts\DateTimeImmutableCast;

class EventData extends BaseData
{
    public function __construct(
        #[Cast(new DateTimeCast('Y-m-d'))]
        public readonly DateTime $startsAt,

        #[Cast(new DateTimeImmutableCast('Y-m-d H:i:s', timezone: 'UTC'))]
        public readonly DateTimeImmutable $createdAt,
    ) {}
}
```

::: danger Untrusted input
Without `inputFormat` or `strict: true` the cast accepts any string PHP's date parser understands, including `'tomorrow'`, `'+10 years'` and `'@1700000000'`. For request input, webhooks and imports, always pass one of them. See [Untrusted Input](#untrusted-input).
:::

## Constructor Parameters

```php
new DateTimeCast(
    outputFormat: 'Y-m-d',          // format used by toArray() / set()
    inputFormat:  null,             // format to parse input; null = auto-detect
    timezone:     'UTC',            // string or DateTimeZone, null = system default
    strict:       false,            // true = accept only the formats above
)
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$outputFormat` | `string` | required | PHP date format string for serialization |
| `$inputFormat` | `?string` | `null` | PHP date format to parse input; `null` tries the output format, then `new DateTime(...)` (flexible) |
| `$timezone` | `DateTimeZone\|string\|null` | `null` | Timezone for parsed values |
| `$strict` | `bool` | `false` | Accept only `$inputFormat` and `$outputFormat`, never the flexible `new DateTime(...)` parser |

## Examples

```php
// Auto-detect input format
#[Cast(new DateTimeCast('Y-m-d'))]
// '2025-06-15' and '2025-06-15T12:00:00Z' both parse. For trusted input only:
// relative strings such as '+10 years' are not rejected.
// PHP reads slashes as month/day: '05/06/2025' is 6 May, '15/06/2025' fails.

// Explicit input format
#[Cast(new DateTimeCast('Y-m-d', inputFormat: 'd/m/Y'))]
// '15/06/2025' is accepted, and so is '2025-06-15', the cast's own output.
// '31/02/2025' is rejected rather than rolled over to 3 March.

// With timezone
#[Cast(new DateTimeCast('Y-m-d H:i:s', timezone: 'Europe/Kyiv'))]
```

## Untrusted Input

Without an `inputFormat` the cast falls back to PHP's free-form parser, which also accepts relative expressions: `'tomorrow'`, `'+10 years'`, `'@1700000000'`. For a value that comes from a client, such as an expiry or payment date, this lets the sender choose a date you did not expect. Pass `strict: true`, or an `inputFormat` if the client sends another format than you write:

```php
#[Cast(new DateTimeImmutableCast('Y-m-d', strict: true))]
// '2025-06-15' is accepted; 'tomorrow' and '+10 years' throw InvalidArgumentException.
```

An `inputFormat` already limits the cast to its formats, so `strict` changes nothing next to it.

## Null Handling

Returns `null` if the input is `null`. Throws `InvalidArgumentException` if the input is non-null but unparseable. An empty or whitespace-only string is never a date and is rejected as well; up to 3.1.0 it hydrated to the current time. To read it as `null`, add [`NullifyEmptyStringValuePipe`](../features/pipes.md).

## Parsing Rules

- The cast always reads its own output: a value in `outputFormat` is accepted, so `from($data->toArray())` works with any `inputFormat`.
- Parsing by a format is strict. A date that does not exist (`31/02/2025`, `99/99/2025`) is rejected, and fields the format leaves out are zero rather than taken from the clock: `inputFormat: 'Y-m-d'` gives midnight. A format that already contains `!` or `|` is used as given.

## File Cache Compatibility

Both `DateTimeCast` and `DateTimeImmutableCast` are fully file-cacheable. Timezone is stored as a string (not `DateTimeZone` object) to ensure `var_export()` / `__set_state()` round-trips safely.
