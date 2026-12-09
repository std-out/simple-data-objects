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

## Constructor Parameters

```php
new DateTimeCast(
    outputFormat: 'Y-m-d',          // format used by toArray() / set()
    inputFormat:  null,             // format to parse input; null = auto-detect
    timezone:     'UTC',            // string or DateTimeZone, null = system default
)
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$outputFormat` | `string` | required | PHP date format string for serialization |
| `$inputFormat` | `?string` | `null` | PHP date format to parse input; `null` tries the output format, then `new DateTime(...)` (flexible) |
| `$timezone` | `DateTimeZone\|string\|null` | `null` | Timezone for parsed values |

## Examples

```php
// Auto-detect input format
#[Cast(new DateTimeCast('Y-m-d'))]
// '2025-06-15', '2025-06-15T12:00:00Z', 'tomorrow' all parse.
// PHP reads slashes as month/day: '05/06/2025' is 6 May, '15/06/2025' fails.

// Strict input format
#[Cast(new DateTimeCast('Y-m-d', inputFormat: 'd/m/Y'))]
// '15/06/2025' is accepted, and so is '2025-06-15', the cast's own output.
// '31/02/2025' is rejected rather than rolled over to 3 March.

// With timezone
#[Cast(new DateTimeCast('Y-m-d H:i:s', timezone: 'Europe/Kyiv'))]
```

## Null Handling

Returns `null` if the input is `null`. Throws `InvalidArgumentException` if the input is non-null but unparseable.

## Parsing Rules

- The cast always reads its own output: a value in `outputFormat` is accepted, so `from($data->toArray())` works with any `inputFormat`.
- Parsing by a format is strict. A date that does not exist (`31/02/2025`, `99/99/2025`) is rejected, and fields the format leaves out are zero rather than taken from the clock: `inputFormat: 'Y-m-d'` gives midnight. A format that already contains `!` or `|` is used as given.

## File Cache Compatibility

Both `DateTimeCast` and `DateTimeImmutableCast` are fully file-cacheable. Timezone is stored as a string (not `DateTimeZone` object) to ensure `var_export()` / `__set_state()` round-trips safely.
