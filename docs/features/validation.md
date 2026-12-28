# Validation

Validation is driven by `#[Rules([...])]` attributes on constructor parameters. Under the hood it uses Laravel's `Illuminate\Validation\Factory`, which means the full power of Laravel's rule system is available — including `Rule` objects, closures, and `after` hooks.

## Declaring Rules

```php
use StdOut\SimpleDataObjects\Attributes\Rules;
use Illuminate\Validation\Rules\Password;

class RegisterData extends BaseData
{
    public function __construct(
        #[Rules(['required', 'string', 'max:100'])]
        public readonly string $name,

        #[Rules(['required', 'email:rfc,dns'])]
        public readonly string $email,

        #[Rules(['required', new Password->min(8)->letters()->numbers()->symbols()])]
        public readonly string $password,

        #[Rules(['nullable', 'string', 'min:3', 'max:20'])]
        public readonly ?string $username = null,
    ) {}
}
```

## Auto-Inferring Rules from Types

Writing `#[Rules]` on every property is optional — [`#[InferRules]`](../attributes/infer-rules.md) generates them from the property types instead, including recursive dot-notation for nested DTOs and collections:

```php
use StdOut\SimpleDataObjects\Attributes\InferRules;

#[InferRules]
class RegisterData extends BaseData
{
    public function __construct(
        public readonly string $name,        // → ['required', 'string']
        public readonly ?string $bio = null,  // → ['nullable', 'string']
    ) {}
}
```

## Input Names with a Dot

An input name containing a dot, such as `#[MapInputName('contact.email')]`, is a literal key: hydration reads `$data['contact.email']`, not `$data['contact']['email']`, and its rules are registered with the dot escaped so Laravel validates that same key. Errors are reported under `contact.email`.

## Nested Data Classes

The rules of a nested data class, and of the item class of a [`#[DataCollection]`](../attributes/data-collection.md), apply when the parent is validated, under a dot-prefixed key. The parent needs no `#[InferRules]` for this:

```php
class AddressData extends BaseData
{
    public function __construct(
        #[Rules(['required', 'string', 'size:5'])]
        public readonly string $zip,
    ) {}
}

class CustomerData extends BaseData
{
    public function __construct(
        public readonly AddressData $address,
        #[DataCollection(AddressData::class)]
        public readonly TypedDataCollection $shipping,
        public readonly ?AddressData $billing = null,
    ) {}
}

CustomerData::fromValidated([
    'address' => ['zip' => '123'],
    'shipping' => [['zip' => '01001'], ['zip' => '1']],
]);
// ValidationException: 'address.zip', 'shipping.1.zip'
```

A nested property that is nullable, has a default or is [`Optional`](./optional.md) is validated only when its value is present as an array: an absent or `null` `billing` does not make `billing.zip` required. A nested class's own nested properties follow the same rules at every depth, including self-referential classes. A [`#[Discriminator]`](../attributes/discriminator.md) base resolves to its concrete class first, and that class's rules apply.

A nested value or collection item that is already an instance of the expected class is kept as it is: its nested rules are skipped and hydration receives that same instance, as with `fromValidated($instance)`. Rules declared on the property itself still apply, except `array` on a nested object, and arrays in the same collection are validated under their own index. A `distinct` rule compares only the items given as data.

The rules of a [`#[Flatten]`](../attributes/flatten.md#validation) property apply to the parent's own keys; for a nullable or defaulted one, only when the input holds at least one of the nested class's keys.

In 2.x the nested rules applied only when the parent had `#[InferRules]`; see [`UPGRADE-3.0.md`](https://github.com/std-out/simple-data-objects/blob/main/UPGRADE-3.0.md).

## fromValidated() — Validate then Hydrate

Runs the [pipes](./pipes.md#pipes-and-validation), validates the piped values, then hydrates them. Throws `Illuminate\Validation\ValidationException` if validation fails; returns a hydrated instance on success. A rule that throws while evaluating the input (for example, on some Laravel versions, `max:100` on `INF` from a JSON `1e400`) is reported the same way, as a single `'$input' => ['Input could not be validated.']` error, so the response is a 422 rather than a 500. The same applies to `validate()`.

```php
use Illuminate\Validation\ValidationException;

try {
    $data = RegisterData::fromValidated($request->all());
} catch (ValidationException $e) {
    $errors = $e->errors();
    // ['email' => ['The email field must be a valid email address.']]
}
```

## validate() — Only Validate

Validate without hydrating. Useful to check data at a boundary before passing it further.

```php
RegisterData::validate($request->all()); // throws or returns void
```

## from() — Skip Validation

`from()` never validates. Use it for trusted internal data (seeds, tests, internal transformations):

```php
$data = RegisterData::from($trustedArray); // no validation
```

## Validation Errors

All fields are validated at once. The `ValidationException` contains all field errors:

```php
try {
    RegisterData::fromValidated([]);
} catch (ValidationException $e) {
    $e->errors();
    // [
    //   'name'     => ['The name field is required.'],
    //   'email'    => ['The email field is required.'],
    //   'password' => ['The password field is required.'],
    // ]
}
```

## Standalone Usage (without Laravel)

When no Laravel container is present, a minimal `Illuminate\Validation\Factory` is bootstrapped automatically with English messages:

```php
// Works in any PHP 8.4+ project
RegisterData::validate(['email' => 'bad']); // throws ValidationException
```

## Custom Validator Factory

Inject your own factory for custom translation, custom rules, or testing:

```php
use Illuminate\Validation\Factory;

BaseData::setValidatorFactory($myFactory);
```

## Laravel: fromRequest() Auto-validates

When using `HasLaravelIntegration`, `fromRequest()` calls `fromValidated()` automatically:

```php
class CreateUserController
{
    public function __invoke(Request $request): JsonResponse
    {
        // Validates #[Rules] + hydrates, or throws ValidationException
        $data = UserData::fromRequest($request);

        return $data->toResponse($request);
    }
}
```

## Collecting every error: fromValidatedResult()

`fromValidated()`/`validate()` throw on the first problem. To collect every error of the input instead — merging `#[Rules]` failures with hydration failures into one map, with dot-paths for nested DTOs and collections — see [`fromResult()` — Error Accumulation](./error-accumulation.md). Only an error in a data class itself [is thrown](./error-accumulation.md#what-is-thrown).
