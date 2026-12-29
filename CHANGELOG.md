# Changelog

All notable changes to `std-out/simple-data-objects` are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.8.0] — 2026-12-29

### Fixed
- The value of a `#[Sensitive]` property no longer leaks through the message of
  an exception thrown by its `set` hook. `fromResult()` and
  `fromValidatedResult()` listed the message as it was for a class without a
  constructor and for a promoted property, and `from()`, `fromValidated()`,
  `fromLazy()` and `with()` let the exception through for every kind of class.
  They now report `Invalid value for sensitive field '…' of …` and drop the
  original exception, as for a cast.
- `fromResult()` no longer throws when the `set` hook of a `#[Flatten]`
  property, or of a nested or collection property that is absent, throws in a
  class without a constructor. The failure is reported under the field's key.
- An error of a `set` hook in `errors()` has control characters escaped in a
  class without a constructor too.
- With `zend.exception_ignore_args=Off`, the stack trace of a redacted error no
  longer holds the original exception as an argument.

### Changed
- `from()`, `fromValidated()`, `fromLazy()` and `with()` throw
  `DataHydrationException` when the `set` hook of a `#[Sensitive]` property
  throws, instead of the hook's own exception.
- The metadata cache format is `sdo-cache-15`; older files are rebuilt.
- `.oss-scanner` and `.gitattributes` are no longer part of the Composer
  archive.

### Documentation
- `EncryptedCast`: warnings that `env:` does not see `.env` under
  `php artisan config:cache`, with a key provider that reads `config()`, and
  that renaming the class or property makes stored values unreadable unless
  `context:` is set.
- `DateTimeCast` and `DateTimeImmutableCast`: a warning to pass `strict: true`
  or an `inputFormat` for untrusted input.

## [3.7.1] — 2026-12-29

### Fixed
- 3.7.0 was slower than 3.6.0 in processes that load the package's console
  commands, i.e. `artisan`: about 5–7 % in flat hydration and 6–10 % in
  nested serialization in the public benchmark, with the JIT on. The cause was
  a method added to the `make:data` command; the hydration and serialization
  code had not changed. The method is now a separate class that is loaded only
  when `make:data --from-model` runs. The output of `make:data` is unchanged.

## [3.7.0] — 2026-12-29

### Added
- `hydration_errors_as_422` in `config/simple-data-objects.php`: when `true`,
  request input that passes `#[Rules]` but cannot be hydrated into an injected
  data object is reported as a validation error (422) listing the failed
  fields, without values. The default is `false`: such input stays a 500. An
  error in a data class itself is a 500 either way.

### Changed
- **Behaviour change:** `make:data --from-model` generates `string` instead of
  `float` for `decimal` and `numeric` columns, which a `float` cannot hold
  exactly, and names them in its output with the casts to consider. Existing
  classes are not affected.

## [3.6.0] — 2026-12-28

### Added
- `MoneyCast` takes `rounding`: a `RoundingMode` for a decimal string with
  more fraction digits than the currency, or `null` to reject such an amount.
  `new MoneyCast('USD', rounding: null)` accepts `'1.500'` and rejects
  `'1.005'`. The default is unchanged: `RoundingMode::HalfAwayFromZero`.

### Changed
- **Behaviour change:** a `float` property without a cast rejects `INF`,
  `-INF` and `NAN` with a `DataHydrationException` naming the field, like
  `FloatCast` does. They used to be accepted, and `toJson()` then threw a
  `JsonException`. Use `FloatCast(finite: false)` to accept them.
- **Behaviour change:** `validate()`, `fromValidated()` and
  `fromValidatedResult()` apply the rules of a nullable or defaulted
  `#[Flatten]` property to the flat keys when the input holds at least one key
  of the nested class, which is when hydration builds it. Such rules used to be
  skipped, or applied to the keys under the property's own name, which
  hydration does not read.
- **Behaviour change:** `fromResult()` and `fromValidatedResult()` throw an
  error in a data class itself wherever the class is met. A misconfigured
  nested class used to be listed as an error of its field, and an abstract
  class with a constructor under `$construct`, while the same mistake in
  other places was thrown. Errors in the input are still collected.
- The metadata cache format is `sdo-cache-14`; older files are rebuilt.

### Fixed
- `tryFrom()` throws an error in a nested data class when the field that holds
  it is `#[Sensitive]`. Redaction used to hide the error, so it returned
  `null`. The message names the class error and never the value.
- With `#[InferRules]`, a defaulted, non-nullable `#[Flatten]` property no
  longer requires a key with the property's own name, which made every flat
  input fail validation.
- A rule in `#[Rules]` that starts with `sdo-enum:` is passed to the validator
  as written instead of being read as an inferred enum rule.
- `Money::toDecimal()` with negative decimals is exact for amounts beyond the
  precision of `float`.

## [3.5.0] — 2026-12-28

### Added
- `AsDataCollection::of(ItemData::class, 'storage')` (or
  `AsDataCollection::class.':'.ItemData::class.',storage'`) stores the items
  with an output context, like `AccountData::class.':storage'` for a single
  object, so `#[Hidden(except: ['storage'])]` fields reach the database.
- `from()`, `fromResult()`, `fromLazy()` and `with()` work for a class with a
  `protected` or `private` constructor. `from()` used to throw an `Error`.

### Changed
- **Behaviour change:** `tryFrom()` returns `null` only for input it cannot
  hydrate. An error in the class itself (attributes that cannot be combined, a
  missing collection class, an abstract class without `#[Discriminator]`) is
  thrown, as `from()` throws it; it used to be hidden behind `null`.
- **Behaviour change:** `CommaSeparatedCast` throws `InvalidArgumentException`
  from `toArray()`, `toJson()`, `equals()` and `diff()` when an item contains
  the separator. `['a,b', 'c']` used to be written as `'a,b,c'` and read back
  as three items. The stored format is unchanged.
- **Behaviour change:** a constructor parameter without a property is input
  only. `toArray()` used to raise "Undefined property" and to write `null` for
  it; the key is now absent from the output, `equals()`, `diff()`, JSON Schema
  and TypeScript. `with()` throws `InvalidArgumentException` unless it is
  passed, instead of copying `null`.
- **Behaviour change:** hydrating a class with a variadic constructor
  parameter throws `InvalidArgumentException`, from every factory method,
  `tryFrom()` and `fromResult()` included, and from `with()`. Hydration used to
  accept only a single value for it, and `with()` failed with a `TypeError` or
  nested the values. An object created with `new` is still serialized and
  compared; JSON Schema and TypeScript describe the property that holds the
  values, as an array instead of a single item.
- **Behaviour change:** an anonymous class throws `InvalidArgumentException`
  when its metadata is built, instead of failing with a `ParseError`.
- **Behaviour change:** data classes with the same short name get different
  names in JSON Schema and TypeScript, such as `Billing_ItemData` and
  `Shipping_ItemData`. Names that do not collide are unchanged.
- The metadata cache format is `sdo-cache-13`; older files are rebuilt.

### Fixed
- JSON Schema and TypeScript no longer mix up two data classes with the same
  short name: the second one used to get the schema of the first, and
  TypeScript declared the same interface twice.
- A virtual property with only a `get` hook is written to the output but never
  hydrated, like `#[Computed]`. It used to be required in the input and then
  fail with "Property is read-only". A virtual property with only a `set` hook
  is hydrated and left out of the output, which used to throw.
- `EnumCast` without a `default` on a non-nullable property reports an unknown
  value or `null` as a `DataHydrationException` naming the field, and
  `fromResult()` and `fromValidatedResult()` list it under that field. It used
  to be a `TypeError` from the constructor, listed under `$construct`.
- Parameters given to the container win over the request:
  `app()->make(OrderData::class, ['id' => 1])` builds the object from them. The
  service provider used to ignore them and hydrate from the request.
- The dirty check of a collection cast with a context compares the hidden
  fields that the context stores.

## [3.4.0] — 2026-12-26

### Changed
- Classes with `#[InferRules]` and a backed enum are written to the metadata
  file cache. The inferred enum rule is stored as a reference and built when
  the class is validated; the rule and its messages are unchanged.
- Classes with `EncryptedCast` are written to the metadata file cache when
  every key is given by `env:`, `provider:` or `keyring:`. The file holds only
  those names and the context, never key material, and each process resolves
  the keys when it loads the file. A class with a literal `key:` is still kept
  in memory only.
- `toArray()` and `toJson()` read properties typed `int`, `float`, `string` or
  `bool` without a runtime check, which makes nested and collection
  serialization 2–4% faster.
- Class-level and property-level `#[Pipe]` chains are built once per process
  instead of on every hydration, so hydrating a small class with one or
  two pipes takes about a third less time.
- `equals()` on an object with encrypted fields encrypts them once instead of
  twice when the objects are equal.
- The metadata cache format is `sdo-cache-12`; older files are rebuilt.
- A cache file that cannot be loaded because a key is missing is no longer
  deleted.

## [3.3.0] — 2026-12-24

### Changed
- **Behaviour change:** integers in a JSON string that do not fit into a PHP
  `int` are decoded as strings (`JSON_BIGINT_AS_STRING`) instead of floats, in
  every factory method and in the Eloquent casts. A `string` property keeps
  every digit of `12345678901234567890` (it used to become
  `'1.2345678901235E+19'`), a `float` property still accepts it, an `int`
  property still rejects it, and a `mixed` property now holds the string.

### Fixed
- `with()` carries over private properties, also those declared by a parent
  data class. It used to reset a nullable one to `null` and to throw a
  `TypeError` for the others. Extra properties declared
  `public private(set)` no longer make it throw.
- `TrimCast` with `LOWERCASE` or `UPPERCASE` changes the case of non-ASCII
  text too, like `LowercaseValuePipe` and `UppercaseValuePipe`.
- `fromValidated()` and `fromValidatedResult()` accept a generator or another
  one-shot iterator as a nested object or collection. Validation used to
  consume it, so hydration failed with "Cannot traverse an already closed
  generator" and `fromValidatedResult()` threw. An iterator that fails while it
  is read is reported by `fromValidatedResult()` under `'$input'`.
- `equals()`, `diff()` and the Eloquent casts compare objects held without a
  cast (`DateTimeImmutable`, `Money`, plain value objects) by value instead of
  by identity.
- `toArray()`, `toJson()`, `equals()` and `diff()` read private properties
  declared by a parent data class. They used to raise "Undefined property" and
  to output `null`, so `equals()` ignored a difference in such a property. The
  metadata cache format is `sdo-cache-11`; older files are rebuilt.
- `validate()`, `fromValidated()` and `fromValidatedResult()` accept data
  objects that are already built, as a nested value or as collection items, and
  hydrate with those same instances. Their nested rules are skipped, as for
  `fromValidated($instance)`. Collection items used to fail with "Cannot modify
  readonly property", also from `fromValidatedResult()`, or to have their public
  properties silently set to `null`; a required nested instance was rejected.
- `fromValidatedResult()` reports a rule that throws while it is compiled under
  `'$input'` instead of throwing.
- A `public private(set)` property declared by a parent data class outside its
  constructor is hydrated in a subclass by every factory method and carried
  over by `with()`. It used to fail with "Cannot modify private(set) property".
- Validation of a `#[Flatten]` property reads the same keys as hydration. A
  field sent under an input alias used to be rejected as missing, or passed
  without its rules when it was optional; its errors now use the key that was
  sent. The rules of nullable and defaulted nested data objects and collections
  inside a flattened class, and those of the concrete class of a flattened
  `#[Discriminator]` base, used to be skipped and now apply.
- `php artisan optimize` runs `sdo:warm` only when `cache_path` is set, so it
  no longer reports a failed task with the default configuration.

## [3.2.0] — 2026-12-23

### Added
- `strict` parameter (last, `false` by default) on `DateTimeCast` and
  `DateTimeImmutableCast`. With `strict: true` only the declared formats are
  accepted, never PHP's free-form parser, so `'tomorrow'`, `'+10 years'` and
  `'@1700000000'` are rejected. Recommended for untrusted input.

### Changed
- **Behaviour change:** `#[RejectUnknownKeys]` is inherited by subclasses,
  like `#[UnknownEnumAsNull]`. A subclass of a strict class used to accept
  unknown keys silently; it now rejects them, and combining it with
  `#[Flatten]` or `#[Discriminator]` is an error there too.
- **Behaviour change:** `DateTimeCast` and `DateTimeImmutableCast` reject an
  empty or whitespace-only string with `InvalidArgumentException` instead of
  returning the current time.
- **Behaviour change:** a class that uses `WireableData` and has a
  `#[Sensitive]` field without `#[Hidden]` throws `InvalidArgumentException`
  when its metadata is built, because the Livewire snapshot is readable in
  the browser.
- The metadata cache format is `sdo-cache-10`; older files are rebuilt, so a
  subclass cached before `#[RejectUnknownKeys]` was inherited does not stay
  lenient.

### Security
- `fromResult()` and `fromValidatedResult()` no longer throw a `TypeError`
  when an extra property of a hybrid class rejects its value. The failure is
  reported under the field's input name, without the value for a
  `#[Sensitive]` field.
- `EncryptedCast::set()` always encrypts. `equals()`, `diff()` and the
  Eloquent casts used to switch encryption off for the whole process while
  they compared, so another object serialized at that moment was written in
  plaintext. A custom cast that wraps `EncryptedCast`, or a `#[Computed]`
  method that returns ciphertext, now always compares as different.
- Rejected values are cut to 100 bytes in exception messages, and at most 20
  unknown keys are listed (`$unknownKeys` still holds all of them). The date
  casts no longer repeat PHP's own parser message, and a wrong `MoneyCast`
  currency is masked and escaped like other values.
- Control characters in the messages of failed pipes are escaped in
  `HydrationResult::errors()`.
- When a data class constructor throws, the arguments of the functions it
  called are redacted in the stack trace too, not only its own.

## [3.1.0] — 2026-12-17

### Added
- `#[UnknownEnumAsNull]` class attribute and `unknown_enum` config option
  (`'throw'` by default, or `'null'`; `MetadataRegistry::setUnknownEnum()`
  without Laravel). With either one, a non-null value that matches no case
  of a nullable enum property hydrates `null` instead of throwing.
  Non-nullable enum properties still throw, an explicit `#[Cast]` wins over
  both, and the attribute is inherited by subclasses. Nested data classes and
  `#[DataCollection]` items follow their own class. Changing the config takes
  effect without clearing the metadata cache.

### Changed
- `DateTimeImmutableCast` and `DateTimeCast` prepare their parse formats once
  and parse without an extra method call per value, which makes hydrating a
  DTO with a date about 10% faster. What they accept and reject is unchanged.
- **Documentation:** the Performance page, README and cache guide state that
  the published figures need a warmed file cache, which is off by default,
  and explain why code compiled in memory is slower.

## [3.0.6] — 2026-12-09

### Fixed
- `fromResult()` on a hybrid class (constructor plus extra public
  properties) reports the extra properties' errors together with the
  constructor's, as it does for a class without a constructor, instead of
  dropping them when a constructor field failed.
- `EncryptedCast`, `BlindIndex` and keyrings accept a base64 key only when
  it is the exact encoding of 32 bytes, which rejects most printable
  passphrases of 43–44 base64 characters, such as
  `CorrectHorseBatteryStapleIsMyDatabaseKey123`, that used to pass as
  random keys. Keys made with `random_bytes()` are unaffected.
- `lazyXml()` drops a DTD entity reference from an attribute value, as it
  already did from element text, instead of letting libxml expand an
  internal entity's content into the DTO.

## [3.0.5] — 2026-12-09

### Fixed
- `DateTimeCast` and `DateTimeImmutableCast` always read their own output:
  a value in `outputFormat` is accepted besides `inputFormat`, so
  `from($data->toArray())` works with `inputFormat: 'd/m/Y'`. Without an
  `inputFormat` the output format is tried before PHP's free-form parser,
  so `'d/m/Y'` output is no longer read back as month/day.
- Parsing by a format is strict: a date that does not exist (`31/02/2025`)
  is rejected instead of rolled over, and fields the format leaves out
  are zero instead of taken from the current time. A format that already
  contains `!` or `|` is used as given.
- A value the date casts cannot parse now raises `InvalidArgumentException`,
  as documented, instead of `DateMalformedStringException`. The docs no
  longer claim that `'15/06/2025'` parses without an `inputFormat`.
- `IntegerCast`, `FloatCast` and `BooleanCast` reject what they cannot
  convert without loss, like a property without a cast: `'abc'`, an
  overflowing number, `12.9` for `IntegerCast`, `'1,5'` for `FloatCast`,
  and `'maybe'`, `2` or `-1` for `BooleanCast` raise
  `InvalidArgumentException` instead of becoming `0`, `PHP_INT_MAX` or
  `false`.
- `EnumCast` reads a pure enum back by case name, the way `set()` writes
  it, so `from($data->toArray())` keeps the value instead of turning it
  into `null` or the default.
- `UuidCast` rejects a value with a trailing newline, which its pattern
  let through into the property and the output.
- `#[TransformKeys('snake')]`, `'camel'`, `'studly'` and `'kebab'`, as the
  docs show them, are accepted next to the `TransformKeys::*_CASE`
  constants instead of throwing "Unknown key transform strategy".
- A class whose output keys collide (a `#[Computed]` key or a
  `#[MapOutputName]` equal to another property's key) is rejected when its
  metadata is built, instead of one value silently overwriting the other.
- A nullable or defaulted `#[Flatten]` property round-trips when it is
  absent: `null` writes no key, and input holding none of the nested keys
  gives `null` or the default instead of a missing-field error.
- `fromResult()` and `fromValidatedResult()` run the `#[Pipe]` of a
  `#[Flatten]` property, as `from()` and `fromLazy()` do.
- `fromResult()` rejects a non-iterable `#[DataCollection]` value under the
  field's key, as `from()` does, instead of casting a string or object to
  an array or reporting a scalar under `items.0.$input`.
- A union of a data class or enum with scalar members (`UserData|int`,
  `Status|string`) keeps a value a scalar member accepts, as the
  constructor does, instead of failing to hydrate it into the class.
- `with(field: Optional::missing())`, and an explicit `Optional::missing()`
  in the input, work for nested, enum and collection fields instead of
  trying to hydrate the sentinel.
- `fromLazy()`, `fromValidated()` and `fromValidatedResult()` return an
  instance of the class as it is, like `from()`, instead of re-reading it
  through `toArray()`, which dropped hidden fields and used output names.
- `#[InferRules]` validates a pure enum by case name (`in:Low,High`), as
  hydration reads it, instead of `Rule::enum()`, which rejects every value
  of an enum without `tryFrom()`.
- `#[InferRules]` infers only a presence rule for a `#[Cast]` property and
  for a data class or enum in a union with a scalar member, since rules
  validate the raw input: `'a,b'` for a `CommaSeparatedCast` array no
  longer fails `array`.
- An input name containing a dot is validated under the literal key that
  hydration reads, not as a nested path, so valid input is no longer
  rejected and invalid input no longer passes.
- `lazyXml()` converts scalars by the same lossless rules as `from()`:
  `12abc`, `1,5`, `maybe` or a blank `?int` raise `DataHydrationException`
  instead of becoming `12`, `1.0`, `false` or `0`, and `bool` accepts
  `yes`/`no` and `on`/`off`.
- `lazyXml()` no longer stops with another document's error when the loop
  body parses broken XML and leaves a libxml error behind.
- `lazyXml()` reads an empty element of a nullable nested DTO, such as
  `<vendor/>`, as `null`, as the docs promise, instead of failing on the
  nested class's required fields.
- JSON Schema and TypeScript admit `null` for a nullable nested DTO
  (`oneOf` with `{"type": "null"}`, `AddressData | null`) and for a
  nullable enum (`null` joins its `enum`), as `toJson()` writes it.
- An `in:` rule on an `int` or `float` field gives numeric `enum` values
  and TypeScript literals (`1 | 2 | 3`) instead of strings no value could
  match.
- TypeScript quotes a key that is not an identifier, such as `first-name`
  or `2fa`, instead of writing a `.d.ts` that does not parse.
- TypeScript marks an `#[IgnoreIfNull]` field, and the fields of a nullable
  `#[Flatten]` property, as optional keys, since `toJson()` leaves them
  out; an `#[IgnoreIfNull]` field is typed without `| null`.
- The class generator names a nested class after its sanitized property,
  so keys such as `2fa`, `@meta` or the XML element `g:price` give
  `Field2faData`, `MetaData` and `GPriceData` instead of PHP that does not
  compile.
- The class generator adds `#[TransformKeys(TransformKeys::SNAKE_CASE)]`
  only when every key is its property's snake_case form, so a sample with
  a `fooBar` key next to `order_number` generates a class that reads it.

## [3.0.4] — 2026-12-09

### Fixed
- `DateTimeCast` and `DateTimeImmutableCast` now write a value in the
  cast's timezone (or the default timezone when none is set) when the
  output format has a time of day but no offset. Such a string is read
  back in that timezone, so a value given with another offset came back
  as a different moment after `from($data->toArray())`. Formats with an
  offset and date-only formats are unchanged.
- `fromResult()`, `fromValidatedResult()` and `fromLazy()` no longer
  coerce a union-typed value PHP would convert with loss, such as `1.5`
  for `int|string`, which `from()` rejects. Their compiled hydrators ran
  without strict types unless they were read from the metadata cache.
- A constructor default built with `new`, such as
  `ArrayObject $items = new ArrayObject()`, is now built again for every
  hydrated instance, as PHP does for `new Cart()`. Hydration reused the
  single object read when the metadata was built, so every instance
  shared it and a change to one showed up in all of them.
- `sdo:warm`, `bin/sdo-warm`, `sdo:typescript` and `bin/sdo-typescript`
  now include an abstract `#[Discriminator]` class. They skipped every
  abstract class, so a deploy kept the parent's stale cache file and
  rejected a newly mapped subtype, and the TypeScript output referenced a
  union type it never declared.
- Warming the cache now builds a class's nested rules from the nested
  class's code. It read them from the nested class's cache file before
  that file was rebuilt, so after a change to a nested class's
  `#[Rules]` the parent kept validating with the old ones.
- A backed enum property and `EnumCast` now accept a scalar of the other
  type when it converts without loss, as a scalar property does: `'2'`
  from a query string finds the case backed by `2`, and `404` from JSON
  the case backed by `'404'`. `tryFrom()` threw a `TypeError` for them,
  so a valid value was rejected, an unknown one was reported with the
  `TypeError` message instead of `expected a case of …`, and `EnumCast`
  threw instead of returning its `default`.
- The metadata cache format changed, so cache files written by an earlier
  version are rebuilt on first use.

## [3.0.3] — 2026-12-07

### Fixed
- `fromResult()` and `fromValidatedResult()` no longer reveal the value of a
  `#[Sensitive]` nested data or `#[DataCollection]` property: the nested
  class's errors, which name the rejected value, were copied into
  `errors()` under dotted keys. The property now reports the same
  `Invalid value for sensitive field` message `from()` throws, also when
  a property pipe fails.
- A `#[Sensitive, Flatten]` property is now redacted too, by `from()` as
  well as by `fromResult()`.
- `fromValidatedResult()` no longer reveals the message of a failing pipe
  on a `#[Sensitive]` property, which can name the value. It reports the
  sensitive-field message, as `fromResult()` does.
- The metadata cache format changed, so cache files written by an earlier
  version are rebuilt on first use.

## [3.0.2] — 2026-12-07

### Fixed
- `fromValidated()`, `fromValidatedResult()` and `validate()` now apply a
  nested class's rules to a nested value given as a JSON string, a
  `stdClass`, an `Arrayable` or a `Traversable`, and to collection items
  in those forms. Hydration accepted those forms but validation checked
  only arrays, so a nullable, defaulted or `Optional` nested value passed
  unvalidated, and a valid JSON value for a required one was rejected.
  An instance of the nested class is still used as built.

## [3.0.1] — 2026-12-07

### Fixed
- `fromValidated()`, `fromValidatedResult()` and `validate()` now apply a
  nested class's rules when the value arrives under an alias of a mapped
  property (for example its PHP name next to `#[MapInputName]`). Before,
  a nested `#[Discriminator]` base, or a class whose rules are all on
  nullable, defaulted or `Optional` properties, was hydrated from the
  alias without being validated.
- `from()` and the collection methods convert a scalar property before
  calling the constructor, instead of after the constructor rejects it
  with a `TypeError`. String input for `int`, `float` and
  `bool` properties (CSV rows, query strings, form data) no longer pays
  for an exception and a second constructor call on every row, which
  cost 3.0.0 about a quarter of its CSV import throughput.
- A value under an alias that hydration does not read is no longer
  converted, so it can no longer make `from()` throw.
- The metadata cache format is `sdo-cache-6`: hydrators compiled into
  cache files by 3.0.0 call a method this release removes, so those
  files are rebuilt on first use instead of failing.

## [3.0.0] — 2026-11-27

Every change rejects input that 2.x accepted silently or turned into
something else; see [UPGRADE-3.0.md](UPGRADE-3.0.md).

### Changed (breaking)
- The `#[Rules]` of a nested data class, and of the item class of a
  `#[DataCollection]`, apply when the parent is validated by
  `fromValidated()`, `validate()` or `fromValidatedResult()`, whether or not
  the parent has `#[InferRules]`. In 2.x they were ignored without it (#22).

- `fromValidated()`, `validate()` and `fromValidatedResult()` run the class
  and property pipes before validation, validate the piped values and
  hydrate from them without running the pipes again. In 2.x the rules saw
  the raw input and the pipes ran afterwards. A pipe that throws is a
  validation error under `'$pipeline'` (class pipe) or the property's key.
  `#[RejectUnknownKeys]` still checks the raw input; `from()` is unchanged
  (#23).
- A property typed `int`, `float`, `string` or `bool` without a cast takes
  only values that convert without loss (`"3"` and `3.0` into `int`,
  `"false"` into `bool` as `false`); anything else throws
  `DataHydrationException` naming the field. Union types are checked in
  strict mode. In 2.x PHP's weak coercion applied (`"1.9"` became `1`,
  `"false"` became `true`) (#24).
- A non-null value that matches no case of a nullable enum property throws
  `DataHydrationException` (`tryFrom()` returns `null`, `fromResult()`
  reports the field) instead of becoming `null`. `#[Cast(new EnumCast(...))]`
  keeps the old behaviour (#25).
- An exception from a cast, a property pipe or `#[DataCollection]` during
  hydration is rethrown as `DataHydrationException` ("Invalid value for
  field 'x': ...") with the original as `getPrevious()`. `fromResult()`
  reports that message. Built-in casts reject input of the wrong type with
  `InvalidArgumentException` instead of PHP warnings or errors; `IntegerCast`
  and `FloatCast` reject arrays and objects (#26).
- A legacy `EncryptedCast` key (`$key`, `$env`, `$provider`) that is not 32
  random bytes throws `InvalidArgumentException` when it is the only key.
  Next to `keyring:` it is accepted to read values written with it and
  raises `E_USER_DEPRECATED` (#28).
- `FloatCast` rejects `INF` and `NAN` by default (`finite: true`); pass
  `finite: false` to accept them (#27).

### Fixed
- The `EnumCast` docs named its second argument `fallback`; it is
  `default`.
- A nullable, defaulted or `Optional` nested property that is absent or
  `null` no longer makes the nested class's `required` rules fail. Its
  nested rules apply only when the value is present as an array, at every
  depth, including self-referential classes, which 2.x validated only one
  level deep.

### Internal
- The metadata cache format is `sdo-cache-5`; files written by 2.x are
  rebuilt on first use. `ClassMeta` no longer takes `inferRules`.

## [2.9.0] — 2026-11-27

### Fixed
- `fromValidated()` and `validate()` throw only `ValidationException`. A rule
  that throws while evaluating the input (e.g. `numeric|max:100` on `INF`,
  `NAN` or a JSON `1e400` on Laravel versions whose size rules raise
  `Brick\Math\Exception\NumberFormatException`) surfaced that exception,
  which Laravel turned into a 500; it is now a validation error
  `'$input' => ['Input could not be validated.']`, matching
  `fromValidatedResult()`. A `ValidationException` thrown by a rule, and a
  custom exception class set on the validator, are kept.

### Security
- The `'$construct'` error of `fromResult()` / `fromValidatedResult()` goes
  through the same redaction as the library's own messages: card numbers are
  masked and control characters escaped. For a `TypeError`, PHP's
  `called in … on line …` suffix, which named the library's internal file, is
  dropped.

### Deprecated
- A legacy `EncryptedCast` key (`$key`, `$env` or `$provider`) that is not 32
  random bytes (raw or base64-encoded) raises a silenced `E_USER_DEPRECATED`
  notice when the cast is built. 3.0 will reject it. Generate a key with
  `base64_encode(random_bytes(32))`; the keyring format already requires one.

## [2.8.1] — 2026-11-27

### Security
- An exception thrown by a data class constructor during `from()`, `fromLazy()`
  or `with()` (a `TypeError` for a wrong input type, or the constructor's own
  validation) no longer carries the raw arguments in the constructor's stack
  frame: they are wrapped in `SensitiveParameterValue`, as PHP does for
  `#[\SensitiveParameter]`. The exception's type, message, line and previous
  chain are unchanged.
- File-cached hydrators now carry a cache format marker: a `.meta.php` file
  written by an older version is rebuilt on first use instead of serving the
  old compiled code, so security fixes in generated hydrators take effect
  without `sdo:clear`.

## [2.8.0] — 2026-10-16

### Added
- `vendor/bin/sdo-generate <sample.json|sample.xml|-> <dir>` generates data
  object classes from a sample document: one class per object shape, with
  property types, nested DTOs, `#[DataCollection]` lists and key mapping
  (`#[TransformKeys]`, `#[MapPropertyName]`, XML attributes/text/elements)
  inferred from the values. `--optional` makes keys missing from some objects
  `T|Optional`, so the sample round-trips exactly.
- `DataClassGenerator::fromValue()` and `write()` do the same for any PHP
  array or object.
- `make:data --from-json`, `--from-xml` and `--from-model=... --id=...
  [--with=...]`: the last one generates from a real record, with loaded
  relations as nested classes.

## [2.7.0] — 2026-10-16

### Added
- `FloatCast(finite: true)` rejects `INF` and `NAN` (e.g. `1e400` in JSON)
  at hydration instead of letting `toJson()` fail later. Opt-in.

### Fixed
- `equals()`, `diff()` and the Eloquent casts compare `EncryptedCast` fields
  by their decrypted value. Equal objects no longer differ only because each
  `toArray()` draws a new nonce, and saving an unchanged model no longer
  rewrites the encrypted column. `diff()` still reports ciphertexts, never
  plaintext.
- `#[InferRules]` with a required `#[Flatten]` property rejected valid flat
  input with "address is required"; the nested rules now apply to the
  parent's own keys.

### Changed
- PHPStan runs at level 6: array, iterable and generic types are documented
  across `src`.
- Documentation: XML entity handling, comparison of encrypted and hidden
  fields.

## [2.6.0] — 2026-10-16

### Added
- `CommaSeparatedCast(maxItems: ...)` caps the item count of untrusted input;
  the string is never split past the limit.
- `Support\SensitiveVarDumperCaster::register()` redacts `#[Sensitive]`
  fields in Symfony VarDumper (`dump()`, `dd()`). Opt-in.

### Fixed
- `Money::toDecimal()` is exact for amounts above 2^53 (it went through a
  float before) and about 25% faster.
- `fromValidated()` on large collections under `#[InferRules]` now validates
  in linear time: 8 000 items take 0.2 s instead of 1.3 s. Wildcard rules
  are expanded per item only when the result is identical; rules with `*`
  in their parameters and `distinct` keep the wildcard.
- `toArray($context)` with ever-new context names no longer compiles and
  keeps a serializer per name: contexts not declared in `#[Hidden(except:)]`
  share one serializer, and at most 64 of them are cached per class.

### Changed
- PHPStan (level 5) runs in CI and covers the Laravel traits through the
  classes that use them. `EncryptionKeyring::keys()` is documented as
  `array<array-key, string>`, since numeric key IDs become integer keys.
- New tests pin the ciphertext formats, the blind-index construction, the
  metadata cache defaults and the file-cache edge cases (mutation testing).
- Documentation: deploy order for the metadata cache (warm, then reload
  PHP) and how to protect the cache directory.

## [2.5.0] — 2026-10-16

### Added
- `EncryptedCast(keyring: ...)` with the `EncryptionKeyring` contract turns
  on a new ciphertext format, `v2:<key id>:…` (XChaCha20-Poly1305-IETF):
  - the key ID is stored in the value, so keys rotate without downtime;
  - the value is bound to its class and field (or to `context:`), so a
    ciphertext copied into another field is rejected;
  - the plaintext is padded to 32-byte blocks, hiding card-number length;
  - keys must be 32 random bytes, raw or base64.
  Opt-in: without `keyring:` nothing changes. With a legacy key next to the
  keyring, both formats are read and only the new one is written.
- `EncryptedCast::needsReencryption()` and `forField()` for rotation and
  migration scripts.
- `Support\BlindIndex`: a keyed HMAC-SHA256 to search encrypted columns.
- `Contracts\BindsToField`: casts implementing it learn their class and
  field when metadata is built.

## [2.4.0] — 2026-10-16

### Added
- `EncryptedCast(provider: ...)` with the `EncryptionKeyProvider` contract
  loads the key from a KMS, Vault or HSM instead of the environment.
- `IsEloquentCastable` accepts an output context (`AccountData::class.':storage'`),
  so `#[Hidden(except: ['storage'])]` fields are stored and survive the
  next load. Without a context nothing changes.

### Security
- Input is marked `#[\SensitiveParameter]` in every entry point, compiled
  hydrator, pipe, cast and Eloquent cast, so stack traces no longer carry
  card numbers when `zend.exception_ignore_args` is off.
- The `EncryptedCast` derived key no longer shows up in `var_export()`,
  `(array)` casts or `json_encode()` of the cast or its metadata.
- `DateTimeCast` and `DateTimeImmutableCast` without `inputFormat` mask card
  numbers in PHP's own `DateMalformedStringException`; the exception type
  is unchanged.

## [2.3.0] — 2026-10-16

### Added
- `#[Sensitive]` with the `HasSensitiveFields` trait: the value is kept out of
  hydration error messages, `serialize()` throws while it is set, and
  `var_dump()` / `print_r()` show `[redacted]`. `toArray()` is unchanged.

### Security
- Card numbers (13–19 digits) are masked to the last four digits in every
  library exception message and in `HydrationResult::errors()`.
- `UuidCast`, `MoneyCast`, `DateTimeCast` and `DateTimeImmutableCast` escape
  control characters in their messages.

### Changed
- Messages that contain a 13–19 digit number now show it masked.
- Documentation: `EncryptedCast` page corrected (format, tamper error, key
  requirements, a working key-rotation procedure).
- Releases ship with a source archive, a CycloneDX SBOM and a build
  provenance attestation (`gh attestation verify`). Security reports go
  through GitHub private vulnerability reporting; 2.x is the supported line.

## [2.2.1] — 2026-10-16

### Security
- `#[Rules]` now validate values sent under an input alias
  (`#[MapInputName]`, `#[MapPropertyName]`, `#[MapOutputName]`). Previously
  such values were hydrated unvalidated.
- `#[InferRules]` validates nested `#[Discriminator]` fields and collection
  items against the rules of the concrete class.
- `MoneyCast` rejects amounts outside the `int` range instead of silently
  saturating, and parses decimal strings in linear time (no ReDoS).
- Control characters in exception messages are escaped (no log forging).

### Fixed
- `fromResult()` / `fromValidatedResult()` report input that fails to read or
  validate under `$input` instead of throwing.
- Metadata cache: `sdo:warm` rebuilds stale files; corrupt files are rebuilt;
  an unwritable directory falls back to memory; object defaults without
  `__set_state()` are not persisted; `clearCache()` takes the path literally
  and removes orphaned temp files; temp names are random and files are never
  world-writable.
- `EncryptedCast` rejects arrays and non-`Stringable` objects instead of
  encrypting `"Array"`.

### Changed
- Documentation: Performance page and XML figures now come from the public
  benchmark; new navigation and theme.

## [2.2.0] — 2026-10-05

### Added
- **`migrate-from-laravel-data` agent skill** (`.claude/skills/`) — a Claude
  Code skill that migrates a codebase from `spatie/laravel-data` class by
  class: attributes, casts, validation, call sites and Laravel integration
  points, running the tests after each class and stopping to ask wherever a
  feature has no equivalent. Also covers replacing hand-written XML import
  loops with `lazyXml()`.

### Changed
- **Documentation:** the
  [migration guide](https://std-out.github.io/simple-data-objects/guide/migrating-from-laravel-data)
  is rewritten to match the skill — call-site changes (`collect()`,
  `validateAndCreate()`, the `with()` name clash), the fact that `from()`
  never validates, a Laravel integration section, XML imports, and a longer
  list of what doesn't map over.
- **Documentation:** streaming XML benchmark figures added to the README.

No library code changed in this release.

## [2.1.0] — 2026-10-05

### Added
- **`lazyXml()`** — stream a large XML file into DTOs one element at a time:
  `OfferData::lazyXml($file, 'catalog/shop/offers/offer')` returns a
  `LazyCollection` that never holds more than the current element in memory.
  - One element, one DTO: a property reads the child element with its own
    name, and a child with structure of its own is a nested DTO.
  - **`#[XmlAttribute]`**, **`#[XmlElement('name')]`** and **`#[XmlText]`**
    point a property at an XML attribute, a differently named child element,
    or the element's own text. They only affect `lazyXml()` — array
    hydration and serialization of the same class are unchanged.
  - `int`/`float`/`bool` properties and int-backed enums are converted from
    the declared type; nested `BaseData`, `#[DataCollection]`, `#[Flatten]`,
    `#[Discriminator]` and `array` lists of repeated elements are supported.
  - Elements the DTO doesn't declare are skipped without being materialized.
  - Malformed or unreadable XML throws `DataHydrationException`.
  - Requires `ext-xmlreader` (bundled with PHP by default); nothing changes
    for code that doesn't call it.
- **Documentation:** see [Streaming XML](https://std-out.github.io/simple-data-objects/features/xml).

### Changed
- `ParameterMeta` gains an `xmlSource` field, defaulted in `__set_state()`,
  so `.meta.php` caches written by earlier versions keep loading.

## [2.0.1] — 2026-09-04

### Changed
- **Documentation only:** v2 became the default docs with v1 moved under
  `/v1/`, a migration guide from `spatie/laravel-data` was added, and the
  README's use cases and benchmark context were clarified. No library code
  changed.

## [2.0.0] — 2026-08-09

### Added
- **`Optional`** — a sentinel distinguishing "key absent from input" from an
  explicit `null`, for PATCH-style partial updates. Added as a union member
  on the property type: `public readonly string|Optional $name`.
  - A missing key resolves to `Optional::missing()` instead of a default,
    `null`, or a thrown error. `Optional::isMissing($value)` checks it.
  - **Nullable-optional** (`string|Optional|null $bio`): a present `null`
    still clears the field; only an absent key resolves to missing.
  - **Serialization**: a still-missing field is always omitted from
    `toArray()` and everything built on it (`toJson()`, `only()`,
    `except()`, `diff()`, `equals()`) — unconditional, not opt-in like
    `#[IgnoreIfNull]`. Keeps `from($dto->toArray())` roundtrip-safe.
  - **`definedOnly()`** — `toArray()` under a name that reads clearly at
    PATCH call sites (`$model->update($data->definedOnly())`).
  - **`with()`** copies a missing field through unchanged, and can
    explicitly reset one back to missing via `with(field: Optional::missing())`.
  - **`#[InferRules]`** infers a `sometimes` presence rule instead of
    `required`/`nullable` for an `Optional` field (`sometimes` +
    `nullable` for the nullable-optional case), so PATCH endpoints don't
    end up requiring every field.
  - Works on nested `BaseData` and `#[DataCollection]` fields, and on both
    `from()`/`tryFrom()` and `fromResult()`/`fromValidatedResult()`.
  - **`#[WhenLoaded]` synergy**: an unloaded Eloquent relation is already a
    genuinely absent key, so it resolves to `Optional::missing()` with no
    extra configuration.
  - Cannot be combined with a declared default value or with `#[Flatten]`
    — both throw at metadata-build time.
- **Documentation:** see [Optional — Absent vs Null](https://std-out.github.io/simple-data-objects/features/optional).
- **`#[Hidden(except: [...])]`** — serialization groups/context. A field can now
  be hidden by default and shown only in specific output contexts, instead of
  the previous all-or-nothing behavior; bare `#[Hidden]` is unchanged.
  - **`toArray(context: 'admin')`** (and `toJson()`, `definedOnly()`) picks
    which context to render. Each context compiles its own specialized
    serializer, cached separately — zero runtime branching per field, same
    strategy as the default serializer.
  - Propagates into nested `BaseData`, `#[DataCollection]`, and `#[Flatten]`
    fields automatically.
  - `HasLaravelIntegration::toResponse()` and `PaginatedDataCollection`
    accept the same `context` parameter.
  - Only the default context is written to the `.meta.php` warm cache; other
    contexts compile lazily on first use.
  - `only()`, `except()`, `jsonSerialize()` (and therefore `json_encode($dto)`)
    stay context-free — the former to avoid a breaking variadic-signature
    change, the latter because `JsonSerializable` is a fixed PHP interface.
- **Documentation:** see [#[Hidden]](https://std-out.github.io/simple-data-objects/attributes/hidden).
- **`jsonSchema()` + TypeScript generation** — describe a class's shape (JSON
  Schema draft 2020-12, or a `.d.ts` file) from the same `ClassMeta`/`ParameterMeta`
  hydration/serialization already walk — no extra reflection.
  - `OrderData::jsonSchema(): array` — scalars, nullable (`type: [T, 'null']`),
    enums (`enum: [...]`, backed values or pure-case names), nested `BaseData`
    (`$ref`/`$defs`), `#[DataCollection]` (`array` + `items`), `#[Flatten]`
    (merged inline), `#[Hidden]` (omitted), `Optional` (excluded from
    `required`, not treated as nullable), `#[Discriminator]` (`oneOf`,
    including the `fallback` class).
  - **`ProvidesJsonSchema`** — optional cast interface; every built-in cast
    implements it (`DateTimeCast`/`DateTimeImmutableCast`, `UuidCast`,
    `MoneyCast`, `CommaSeparatedCast`, `EncryptedCast`, `JsonCast`, and the
    plain scalar casts).
  - **`#[Rules]`/`#[InferRules]` best-effort mapping**: `email`, `url`,
    `uuid`, `in:`, `max:`/`min:`/`size:` (context-sensitive: `maxLength` vs
    `maximum` vs `maxItems`) — everything else is silently skipped.
  - **`TypeScriptGenerator`** — one `export interface` per concrete class,
    one `export type X = A | B;` union per `#[Discriminator]` parent. Built
    directly on the JSON Schema per-field resolution; the one divergence is
    optionality — a TS `?:` follows `Optional` specifically (the only thing
    ever missing from `toArray()`/`toJson()` output), not the JSON Schema
    `required` list (which describes hydration input requirements instead).
  - **CLI `bin/sdo-typescript`** and **artisan `sdo:typescript`** — same
    discovery (`CacheWarmer::discover()`) and config
    (`simple-data-objects.paths`) as `sdo:warm`; new
    `simple-data-objects.typescript_output` config key.
- **Documentation:** see [Schema Generation](https://std-out.github.io/simple-data-objects/features/schema-generation).

### Changed
- **Breaking (internal API only):** `Support\TypeResolver::resolve()` now
  returns a 3-element tuple (`[$nestedDataClass, $enumClass, $isOptional]`)
  instead of 2. This is `@internal` support code with a single call site
  (`ClassMetaFactory`), not part of `BaseData`'s public hydration contract
  — no change for consumers of `from()`/`toArray()`/etc.
- **Breaking (internal API only):** `Support\SerializerCompiler` gained
  `$contextualSerializers` (`array<class-string, array<string, Closure>>`,
  non-default contexts only) alongside the existing `$serializers`, which
  keeps its original single-level shape — the default (no-context) path pays
  no extra array-dimension cost. `@internal`, `BaseData::toArray()` already
  updated — no change for consumers.

## [1.23.0] — 2026-08-08

### Added
- **`fromResult()` / `fromValidatedResult()`** — a "safe parse" alternative
  to `from()`/`tryFrom()` that never throws. Every parameter is tried, and
  every failure is collected into a `HydrationResult` instead of aborting
  on the first one.
  - **`HydrationResult`** — `ok()`, `value()` (throws `LogicException` if
    called on a failed result), `valueOrNull()`, `errors()`.
  - **Dot-path errors for nested structure**: a nested `BaseData` or
    `#[DataCollection]` field recurses into the target class's own
    `fromResult()`, merging its errors under `field.name` /
    `field.index.name`. `#[Flatten]` merges flat, with no prefix, since its
    fields already live in the parent's own namespace.
  - `#[RejectUnknownKeys]` reports a `'$unknown'` entry instead of
    aborting; a failing class-level `#[Pipe]` reports `'$pipeline'` (and
    skips per-field extraction, since the transform left the input
    unreliable); a throwing constructor reports `'$construct'`; invalid
    non-array input reports `'$input'`.
  - **`fromValidatedResult()`** merges `#[Rules]`/`#[InferRules]` failures
    into the same error map (the first message per field; a validation
    message wins over a hydration message on the same key).
  - Compiled the same way `from()` is — a specialized closure per class,
    cached separately and lazily — so `from()`/`tryFrom()` pay nothing for
    it, whether or not a class ever calls `fromResult()`.
- **Documentation:** see [fromResult() — Error Accumulation](https://std-out.github.io/simple-data-objects/features/error-accumulation).

## [1.22.0] — 2026-08-05

### Added
- **`#[Computed]`** — adds a derived, method-backed field to serialization
  output. Works on constructor-based, constructor-less, and hybrid classes.
  - Public, non-static, zero-required-parameter methods only; a method
    requiring parameters throws at metadata-build time.
  - Default output key is the method name (subject to the class-level
    `#[TransformKeys]` strategy, same as properties); override with
    `#[Computed('custom_key')]`.
  - The return value is normalized the same way any other field is —
    nested `BaseData`, enums, and `Collection`s serialize correctly.
  - Ignored on input, so `from($dto->toArray())` keeps working;
    `#[RejectUnknownKeys]` treats the computed key as known.
- **Documentation:** see [#[Computed]](https://std-out.github.io/simple-data-objects/attributes/computed).

## [1.21.0] — 2026-08-04

### Added
- **`#[MapPropertyName]` now accepts aliases** — `#[MapPropertyName('user_id', 'userId', 'uid')]`
  tries each input key in order, first one present wins. Serialization still
  uses the first alias, unchanged from before.
- **`#[MapInputName]` / `#[MapOutputName]`** — map hydration and
  serialization keys independently, for APIs migrating a field name over
  time (accept the old key on input, already emit the new key on output).
  `#[MapInputName]` also accepts aliases. Cannot be combined with
  `#[MapPropertyName]` on the same property.
  - **Roundtrip invariant preserved:** whenever the output key diverges from
    the declared input names, it's automatically accepted as a fallback
    input alias too, so `from($dto->toArray())` keeps working.
  - `#[RejectUnknownKeys]` treats every alias and the output key as known.
- **Documentation:** see [#[MapPropertyName]](https://std-out.github.io/simple-data-objects/attributes/map-property-name) and [#[MapInputName] / #[MapOutputName]](https://std-out.github.io/simple-data-objects/attributes/map-input-output-name).

## [1.20.0] — 2026-08-02

### Added
- **`PaginatedDataCollection`** — wraps a Laravel paginator into a
  `{"data":[...],"meta":{...},"links":{...}}` envelope, hydrating items
  through the same compiled hydrator as `from()`.
  - `HasLaravelIntegration::paginatedCollection()` — opt-in entry point,
    e.g. `ItemData::paginatedCollection(Item::paginate(20))`.
  - `Responsable` + `JsonSerializable` — return it directly from a
    controller.
  - No new hard dependency: only `Illuminate\Contracts\Pagination\*`
    (already required via `illuminate/contracts`); `illuminate/pagination`
    is require-dev, needed only by the concrete paginator you pass in.
- **`#[WrapIn]`** — wraps a single object's `toResponse()` payload under a
  key (`{"data": {...}}`), without touching `toArray()`/`toJson()` — the
  `from(toArray())` round-trip stays intact.
- **`toResponse()`** now accepts `status` and `headers` parameters.
- **Documentation:** see [Pagination & Response Envelope](https://std-out.github.io/simple-data-objects/laravel/pagination) and [#[WrapIn]](https://std-out.github.io/simple-data-objects/attributes/wrap-in).

## [1.19.0] — 2026-08-02

### Added
- **`#[InferRules]`** — auto-generate validation rules from property types.
  - Opt-in per class: `string`/`int`/`float`/`bool`/`array` map to their
    matching Laravel rule, enums to `Rule::enum(...)`, all prefixed with
    `required` or `nullable` based on the property's own nullability.
  - **Nested cascade:** a nested `BaseData` or `#[DataCollection]` property
    gets `['required'|'nullable', 'array']` for itself, plus the nested
    class's own rules cascaded under dot notation (`address.city`,
    `items.*.price`). Only cascades through classes that themselves
    contribute rules; self-referential and mutually cyclic `BaseData`
    graphs stop at the cycle instead of recursing forever.
  - **`#[Rules]` interop:** an explicit `#[Rules]` on a property still
    replaces the inferred rule by default — pass `merge: true` to append
    to it instead (`#[Rules(['max:100'], merge: true)]`).
  - Zero runtime cost: resolved once in `ClassMetaFactory::build()` and
    cached like every other rule, same as hand-written `#[Rules]`.
  - **Documentation:** see [#[InferRules]](https://std-out.github.io/simple-data-objects/attributes/infer-rules).

## [1.18.0] — 2026-07-30

### Removed
- **Support for Laravel 10 and 11.** Both majors are past their security-support
  window: every `laravel/framework` release on either line — including the
  newest patch — is now flagged by Packagist's security-advisory database, so
  Composer 2.9+ refuses to install them at all (`config.policy.advisories.block`
  rejects the resolution outright). This isn't a version bump we chose;
  dependency resolution for those majors is no longer possible. Minimum
  supported range is now Laravel 12–13. `illuminate/contracts`,
  `illuminate/support`, `illuminate/validation`, `illuminate/console`,
  `illuminate/database`, and `illuminate/http` all move to `^12.0|^13.0`.

## [1.17.0] — 2026-07-29

### Added
- **`SimpleDataObjectsServiceProvider`** — artisan commands and automatic controller injection.
  - **Manual Registration:** Not auto-discovered — register it yourself in `bootstrap/providers.php`. Every other Laravel-facing piece in this package is already opt-in per-class, and this is the one that adds process-wide container behavior, so turning it on is a deliberate step rather than something that changes behavior for every Laravel app that installs this package.
  - **Automatic Injection & Validation:** Type-hint a `BaseData` subclass that uses `HasLaravelIntegration` as a controller or route-closure parameter and it hydrates + validates from the current request automatically.
    - No `FormRequest` needed.
    - A validation failure still surfaces as the normal `ValidationException` → `422`.
  - **Zero Overhead:** Implemented as a `beforeResolving(BaseData::class, ...)` container hook scoped to `BaseData` and its subclasses, so it adds no overhead to unrelated container resolutions. Classes without `HasLaravelIntegration`, already explicitly bound classes, and abstract base classes are all left alone.
  - **Global Configuration:** Opt out globally with `inject_from_request => false` in the new publishable `config/simple-data-objects.php`.
  - **New Artisan Commands:**
    - `sdo:warm` / `sdo:clear`: Thin wrappers over the existing `CacheWarmer`/`MetadataRegistry`, auto-registered against `php artisan optimize`.
    - `make:data`: A DTO stub generator.
      - `--from-model`: Reads a model's table columns (`Schema::getColumns()`, Laravel 11+) into typed constructor-promoted properties.
      - `--rules`: Adds inferred `#[Rules]`.
      - `--collection`: Adds a doc-comment pointing at the existing `static::collection()`.
  - **Documentation:** See [Service Provider & Commands](https://std-out.github.io/simple-data-objects/laravel/service-provider).

## [1.16.0] — 2026-07-27

### Added
- **`IsEloquentCastable` trait and `AsDataCollection` — Eloquent attribute
  casting.** Assign a data object directly as an Eloquent attribute cast;
  hydration and serialization go through the same `from()`/`toArray()`
  round trip as everywhere else. `AsDataCollection::of(ItemData::class)`
  does the same for a JSON array column. Both casters support Eloquent's
  dirty-check via `compare()`, comparing decoded values instead of raw
  JSON bytes — Laravel 12+ only; on 10.x/11.x, dirty-checking falls back
  to Eloquent's default byte comparison. Works with an abstract
  `#[Discriminator]` class as the cast target. Fully decoupled, like
  `HasLaravelIntegration` and `WireableData`: no dependency on
  `illuminate/database`. See
  [Eloquent Attribute Casting](https://std-out.github.io/simple-data-objects/laravel/eloquent-casting).
- **`#[WhenLoaded]`.** `fromModel()` now hydrates from `$model->attributesToArray()`
  (no relations) and adds a relation only when its property is marked
  `#[WhenLoaded('relationName')]` and the relation is actually loaded;
  otherwise the property falls back to its default like any missing field.
  Works with `#[DataCollection]` for `hasMany`/`belongsToMany` relations. See
  [`#[WhenLoaded]`](https://std-out.github.io/simple-data-objects/attributes/when-loaded).
- **`#[RejectUnknownKeys]` — strict mode.** Hydration throws
  `DataHydrationException` when the input contains a key the class doesn't
  recognize, instead of silently ignoring it — checked against each
  parameter's input name (after `#[MapPropertyName]`/`#[TransformKeys]`),
  before pipes or per-field extraction run. The exception's `$unknownKeys`
  array exposes the offending keys directly. Rejected at metadata-build
  time when combined with `#[Flatten]` or `#[Discriminator]`, since neither
  has a fixed set of keys to check against. See
  [`#[RejectUnknownKeys]`](https://std-out.github.io/simple-data-objects/attributes/reject-unknown-keys).

## [1.15.0] — 2026-07-26

### Added
- **`WireableData` trait — Livewire integration.** Adds `toLivewire()` /
  `fromLivewire()`, delegating to the existing `toArray()`/`from()` round
  trip so casts (enums, `DateTimeCast`, custom casts, ...) apply the same
  way they do everywhere else. Fully decoupled like `HasLaravelIntegration`:
  the package has no dependency on `livewire/livewire`, and the trait does
  not `implements \Livewire\Wireable` itself — that interface is untyped,
  so the trait's methods already satisfy it structurally. The consuming
  class adds `implements \Livewire\Wireable` itself, which is the only
  place `livewire/livewire` needs to be installed. See
  [Livewire Integration](https://std-out.github.io/simple-data-objects/laravel/livewire).

## [1.14.0] — 2026-07-25

### Added
- **`#[Discriminator]` — polymorphic hydration.** An abstract data class can
  now map a discriminator field's value to concrete subclasses:
  `PaymentMethodData::from(['type' => 'card', ...])` returns a
  `CardPaymentData`. Resolution happens inside the compiled hydrator (one
  array lookup — no reflection at runtime) and works across every entry
  point: `from()`, `tryFrom()`, `fromJson()`, `fromLazy()` (the concrete
  class is resolved eagerly, hydration stays deferred), `fromValidated()`
  and `validate()` (which delegate so the concrete subclass's `#[Rules]`
  apply), `collection()`, `lazyCollection()`, nested properties typed as
  the abstract base, and `#[DataCollection]` of the base. Supports string
  and integer map keys, `BackedEnum` input values, an optional `fallback`
  class for missing/unmapped values, and multi-level hierarchies (a map
  target may itself be a `#[Discriminator]` class). All configuration
  errors — non-abstract class, empty map, unknown or foreign target
  classes — are caught at metadata-build time, and the compiled dispatcher
  persists through the metadata file cache like any other hydrator.

## [1.13.0] — 2026-07-24

### Fixed
- `BaseData` subclasses declared **without a constructor** (plain typed
  property declarations, e.g. `public ?string $name = null;`) previously
  hydrated to a default-initialized instance with the entire input array
  silently discarded, and `toArray()` always returned `[]`. Both now work
  correctly, including `readonly` properties, `fromLazy()`, and `with()`.

### Added
- **Constructor-less and hybrid DTOs.** A `BaseData` subclass no longer needs
  a constructor — plain typed property declarations are hydrated via
  post-construction assignment instead. Classes may also mix both styles: a
  constructor with promoted properties plus additional plain properties
  declared in the class body are hydrated together, in one call. Both styles
  support the full attribute set (`#[Cast]`, `#[DataCollection]`,
  `#[Flatten]`, `#[Hidden]`, `#[IgnoreIfNull]`, `#[MapPropertyName]`,
  `#[Pipe]`, `#[Rules]`) and readonly properties. Only public, non-static,
  typed properties are considered — static, private/protected, and untyped
  properties are ignored, same as they always were for constructor
  parameters. Pure constructor-only classes (the common case) compile to
  byte-identical code — zero behavior or performance change.

## [1.12.0] — 2026-07-22

### Added
- `MoneyCast` and `ValueObjects\Money` — a small immutable money value
  object (minor units + currency) instead of floats. Accepts int minor
  units, a decimal string, an `['amount' => ..., 'currency' => ...]` array,
  or an existing `Money` on hydration; serializes back to int minor units.
  Currency is fixed per field via the cast constructor and validated on
  both directions; raw `float` input is rejected. Decimal-string parsing
  is done without float arithmetic, so equally-precise half-cent amounts
  round consistently (e.g. `"1.005"` and `"2.005"` no longer drift apart
  depending on binary float representation).

## [1.11.0] — 2026-07-15

### Added
- `CommaSeparatedCast` — splits a delimited string into an array on
  hydration and joins it back on serialization (`separator` and `trim`
  are configurable; default `,` and `true`).

## [1.10.0] — 2026-07-15

### Added
- `UuidCast` — validates RFC 4122 UUID strings on hydration and normalizes
  to lowercase on both hydration and serialization. Invalid input throws
  `InvalidArgumentException`.

## [1.9.0] — 2026-07-15

### Added
- `LowercaseValuePipe` and `UppercaseValuePipe` — case normalization for
  `#[Pipe]`-attributed properties (e.g. emails, currency/country codes).
  Non-string values pass through untouched, matching `TrimValuePipe`'s contract.

### Changed
- Documentation site: custom VitePress theme with breadcrumb navigation.

## [1.8.0] — 2026-07-03

### Changed
- Slimmer Composer installs: dev-only files (tests, docs, CI config, Docker setup)
  are now excluded from dist archives via `.gitattributes` export-ignore.

## [1.7.2] — 2026-07-03

### Added
- **Universal `from()`** — a single factory that accepts arrays (unchanged fast
  path), Eloquent models and any `Arrayable`, `stdClass`, `JsonSerializable`,
  any `Traversable`, JSON strings, plain objects with public properties, and
  same-class instances (returned as-is). All detection lives on the cold path —
  the hot array path executes the same opcodes as before.
- **`BaseData::fromLazy()`** — lazy hydration built on native PHP 8.4 lazy
  ghosts; hydration runs on first property access. With ~10% of objects
  actually read: ~3× faster on cast-heavy DTOs, ~6× with nested collections.
- Integrations documentation: Plain PHP, Laravel, Symfony, Slim/PSR-7, plus an
  `opcache.preload` recipe.

### Changed
- `fromJson()` is now an explicit alias of `from()`.
- Compiled hydrator is hoisted out of collection loops
  (`TypedDataCollection::of()`, `lazyCollection()`): +19% on collection
  hydration (220k → 267k ops/s).

### Fixed
- `HydratorCompiler::compile()` now fails fast when given a non-`BaseData`
  class (e.g. via `TypedDataCollection::of()`).

## [1.4.3] — 2026-07-02

### Added
- **Compiled hot path** — `from()` and `toArray()` now execute a specialized
  closure generated per data class: plain properties become inline array
  reads. Steady-state throughput: hydration ~2.6×, serialization ~2.2× over
  the previous interpreted path. Behavior is unchanged.
- **`vendor/bin/sdo-warm`** + `Support\CacheWarmer` — pre-build the metadata
  cache on deploy; scans PSR-4 dirs from `composer.json` for concrete
  `BaseData` subclasses, fails fast on invalid DTO definitions.
- **`BaseData::lazyCollection()`** — stream large iterables with a flat memory
  profile (~0.26 MB peak for 50k rows vs ~13 MB materialized).

### Changed
- Cache format v2: `.meta.php` files now carry the compiled hydrator and
  serializer alongside the metadata — a warmed FPM worker pays neither
  reflection nor `eval` (opcache serves the whole file). Legacy v1 cache files
  still load.
- `ParameterMeta::$isPlain` is precomputed so hot paths skip `ValueCaster`
  entirely for plain properties.

### Removed
- The interpreted `Hydrator` (fully replaced by compiled hydrators).

## [1.1.15] — 2026-07-02

### Added
- Tests for `EncryptedCast` and expanded enum-handling coverage.

### Changed
- Improved enum handling and metadata caching.
- CI: dynamic coverage badge, updated GitHub Actions.

## [1.0.0] — 2026-07-01

First stable release. **100% test coverage**, enforced in CI ever since.

### Added
- **`#[Pipe]`** — middleware-style input preprocessing at class or property
  level, with built-in pipes: `TrimStringsPipe`, `NullifyEmptyStringsPipe`,
  `TrimValuePipe`, `NullifyEmptyStringValuePipe`.
- **`#[TransformKeys]`** — class-level key transformation (snake, studly,
  kebab strategies) via `KeyTransformer`.
- **File-based metadata cache** — `MetadataRegistry::setStoragePath()` with
  atomic writes, `__set_state`-based serialization, and an exportability guard.
- New API surface: `tryFrom()`, `only()`, `except()`, `with()`, `diff()`,
  `equals()`, `fromJson()`, `fromValidated()`, `TypedDataCollection::last()`.
- `bin/check-coverage.php` — CI gate that fails below 100% coverage.

## [0.6.7] — 2026-06-27

### Added
- Exportable metadata via `__set_state` (groundwork for the file cache).

### Changed
- Hardened `EncryptedCast` (XSalsa20-Poly1305 via libsodium).

## [0.6.3] — 2026-06-27

### Added
- **Validation** via the `#[Rules]` attribute — works inside Laravel and
  standalone, no app container required.
- Data manipulation methods and first pass of metadata caching.

## [0.3.0] — 2026-06-26

### Added
- Advanced casting and `#[IgnoreIfNull]` — omit `null` fields from output.

## [0.2.1] — 2026-06-26

### Added
- **`#[Cast]`** attribute and the value-casting engine with the first set of
  built-in casts.

## [0.1.0] — 2026-06-26

Initial release.

### Added
- `BaseData` — attribute-driven DTOs for PHP 8.4+: hydration via `from()`,
  serialization via `toArray()` / `toJson()`.
- Typed collections, Laravel integration (`fromRequest()`, `fromModel()`,
  `toResponse()`).
- CI pipeline: tests across Laravel 10–13 and a scheduled `composer audit`.

[Unreleased]: https://github.com/std-out/simple-data-objects/compare/v3.8.0...HEAD
[3.8.0]: https://github.com/std-out/simple-data-objects/compare/v3.7.1...v3.8.0
[3.7.1]: https://github.com/std-out/simple-data-objects/compare/v3.7.0...v3.7.1
[3.7.0]: https://github.com/std-out/simple-data-objects/compare/v3.6.0...v3.7.0
[3.6.0]: https://github.com/std-out/simple-data-objects/compare/v3.5.0...v3.6.0
[3.5.0]: https://github.com/std-out/simple-data-objects/compare/v3.4.0...v3.5.0
[3.4.0]: https://github.com/std-out/simple-data-objects/compare/v3.3.0...v3.4.0
[3.3.0]: https://github.com/std-out/simple-data-objects/compare/v3.2.0...v3.3.0
[3.2.0]: https://github.com/std-out/simple-data-objects/compare/v3.1.0...v3.2.0
[3.1.0]: https://github.com/std-out/simple-data-objects/compare/v3.0.6...v3.1.0
[3.0.6]: https://github.com/std-out/simple-data-objects/compare/v3.0.5...v3.0.6
[3.0.5]: https://github.com/std-out/simple-data-objects/compare/v3.0.4...v3.0.5
[3.0.4]: https://github.com/std-out/simple-data-objects/compare/v3.0.3...v3.0.4
[3.0.3]: https://github.com/std-out/simple-data-objects/compare/v3.0.2...v3.0.3
[3.0.2]: https://github.com/std-out/simple-data-objects/compare/v3.0.1...v3.0.2
[3.0.1]: https://github.com/std-out/simple-data-objects/compare/v3.0.0...v3.0.1
[3.0.0]: https://github.com/std-out/simple-data-objects/compare/v2.9.0...v3.0.0
[2.9.0]: https://github.com/std-out/simple-data-objects/compare/v2.8.1...v2.9.0
[2.8.1]: https://github.com/std-out/simple-data-objects/compare/v2.8.0...v2.8.1
[2.8.0]: https://github.com/std-out/simple-data-objects/compare/v2.7.0...v2.8.0
[2.7.0]: https://github.com/std-out/simple-data-objects/compare/v2.6.0...v2.7.0
[2.6.0]: https://github.com/std-out/simple-data-objects/compare/v2.5.0...v2.6.0
[2.5.0]: https://github.com/std-out/simple-data-objects/compare/v2.4.0...v2.5.0
[2.4.0]: https://github.com/std-out/simple-data-objects/compare/v2.3.0...v2.4.0
[2.3.0]: https://github.com/std-out/simple-data-objects/compare/v2.2.1...v2.3.0
[2.2.1]: https://github.com/std-out/simple-data-objects/compare/v2.2.0...v2.2.1
[1.8.0]: https://github.com/std-out/simple-data-objects/compare/v1.7.2...v1.8.0
[1.7.2]: https://github.com/std-out/simple-data-objects/compare/v1.4.3...v1.7.2
[1.4.3]: https://github.com/std-out/simple-data-objects/compare/v1.1.15...v1.4.3
[1.1.15]: https://github.com/std-out/simple-data-objects/compare/v1.0.0...v1.1.15
[1.0.0]: https://github.com/std-out/simple-data-objects/compare/v0.6.7...v1.0.0
[0.6.7]: https://github.com/std-out/simple-data-objects/compare/v0.6.3...v0.6.7
[0.6.3]: https://github.com/std-out/simple-data-objects/compare/v0.3.0...v0.6.3
[0.3.0]: https://github.com/std-out/simple-data-objects/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/std-out/simple-data-objects/compare/v0.1.0...v0.2.1
[0.1.0]: https://github.com/std-out/simple-data-objects/releases/tag/v0.1.0
