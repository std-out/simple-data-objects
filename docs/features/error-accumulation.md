# fromResult() — Error Accumulation

`from()`/`tryFrom()` are fail-fast: the first invalid field throws (or `tryFrom()` swallows it and returns `null`, losing the reason). `fromResult()` is the "safe parse" alternative — analogous to zod's `safeParse` or pydantic's `ValidationError` — invalid input never makes it throw; it tries every field and returns every problem at once.

```php
use StdOut\SimpleDataObjects\HydrationResult;

$result = OrderData::fromResult($input);

$result->ok();          // bool
$result->value();       // OrderData — throws LogicException if !ok()
$result->valueOrNull(); // OrderData|null
$result->errors();      // ['deliveryDate' => 'Invalid date format', 'items.2.price' => '...']
```

## Dot-path errors for nested DTOs and collections

A nested `BaseData` property or a `#[DataCollection]` recurses into the target class's own `fromResult()`, so a failure several levels deep is still reported with a precise path:

```php
class OrderData extends BaseData
{
    public function __construct(
        public readonly string $customerName,
        public readonly AddressData $shippingAddress,
        #[DataCollection(ItemData::class)]
        public readonly TypedDataCollection $items,
    ) {}
}

$result = OrderData::fromResult([
    'customerName' => 'Ada',
    'shippingAddress' => ['street' => '1 Ave'],       // missing 'city'
    'items' => [
        ['sku' => 'A', 'price' => 10],
        ['sku' => 'B'],                                // missing 'price'
    ],
]);

$result->errors();
// [
//   'shippingAddress.city' => "Missing required field 'city' for AddressData.",
//   'items.1.price' => "Missing required field 'price' for ItemData.",
// ]
```

[`#[Flatten]`](../attributes/flatten.md) fields are the one exception: since a flattened DTO's keys already live in the parent's own namespace, its errors merge in without a prefix.

## What's never a per-field error

- `#[RejectUnknownKeys]` reports unrecognized keys as a single `'$unknown'` entry, alongside any field errors — it doesn't abort the rest of the accumulation.
- A failing class-level [`#[Pipe]`](../attributes/pipe.md) reports a single `'$pipeline'` entry. Since the array transform itself failed, per-field extraction is skipped for that call — there's nothing reliable left to read.
- An exception from the constructor itself (e.g. an invariant check in the constructor body) is reported as `'$construct'`. The message is passed through the same redaction as the library's own messages: card numbers are masked and control characters escaped. For a `TypeError` PHP's `called in … on line …` suffix is dropped, so no internal file path reaches the response.
- Invalid non-array input (a malformed JSON string, or a type `InputNormalizer` can't convert) is reported as `'$input'`. So is a nested iterator that throws while `fromValidatedResult()` reads it.

## What is thrown

An error in a data class itself is a bug in the code, not in the input, so `fromResult()` and `fromValidatedResult()` throw it, exactly as `from()` and [`tryFrom()`](./hydration.md) do:

- attributes or a configuration that cannot be combined, an unsupported type, a missing `#[DataCollection]` class;
- a variadic constructor;
- an abstract class without `#[Discriminator]`.

It does not matter where the class is met: at the top level, in a nested property, in a collection or in a `#[Flatten]` property. For a nested class the exception is a `DataHydrationException` that names the field, with the original error as `getPrevious()`. If that field is [`#[Sensitive]`](../attributes/sensitive.md), the message still names the class error, and the previous exception is dropped.

A class is checked when the input reaches it: a misconfigured class behind a nullable property that is not sent is not reported.

## fromValidatedResult() — merge in Rules validation too

Runs `fromResult()` and, if the class declares `#[Rules]` (or [`#[InferRules]`](../attributes/infer-rules.md)), also validates the input and merges in the first message per failing rule. A class with [pipes](./pipes.md#pipes-and-validation) is piped once, then validated and hydrated from the piped values. A validation message wins over a hydration message on the same key.

```php
$result = OrderData::fromValidatedResult($request->all());

if (! $result->ok()) {
    return response()->json(['errors' => $result->errors()], 422);
}

$order = $result->value();
```

## Performance

`fromResult()` compiles its own specialized closure per class — the same code-generation strategy `from()` uses, not an interpreted walk over metadata — so it stays fast even though it collects every error. It's compiled lazily and cached separately from `from()`'s hydrator: classes that never call `fromResult()` pay nothing for it, and `from()`/`tryFrom()` are completely unaffected either way.
