# Comparison — equals() & diff()

## equals()

Returns `true` if both DTOs have the same class and equivalent `toArray()` output:

```php
$a = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
$b = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
$c = UserData::from(['name' => 'Bob',   'email' => 'bob@example.com']);

$a->equals($b); // true
$a->equals($c); // false
$a->equals($a); // true (reflexive)
```

Comparison is **value-based**, not reference-based:

```php
$a === $b;      // false — different objects
$a->equals($b); // true  — same data
```

Objects of **different classes are never equal**, even if their `toArray()` output happens to match:

```php
$user  = UserData::from(['name' => 'Alice']);
$admin = AdminData::from(['name' => 'Alice']);

$user->equals($admin); // false — different classes
```

## diff()

Returns an array of fields that differ between two DTOs. Each entry is `[this_value, other_value]`:

```php
$a = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
$b = UserData::from(['name' => 'Bob',   'email' => 'alice@example.com', 'phone' => '123']);

$a->diff($b);
// [
//   'name'  => ['Alice', 'Bob'],
//   'phone' => [null, '123'],
// ]
```

An empty array means the objects are equal:

```php
$a->diff($b) === []; // equivalent to $a->equals($b)
```

## Diff on Casted Fields

`diff()` compares serialized values (output of `toArray()`), so casts are applied before comparison:

```php
$a = EventData::from(['name' => 'Conf', 'startsAt' => '2024-01-01']);
$b = EventData::from(['name' => 'Conf', 'startsAt' => '2025-06-15']);

$a->diff($b);
// ['startsAt' => ['2024-01-01', '2025-06-15']]
```

## Objects Without a Cast

An object held without a `#[Cast]` stays an object in `toArray()`. Both methods compare such objects by value, at any depth of arrays and nested DTOs:

- date objects of the same class are equal when they are the same instant, whatever their time zones;
- other objects are equal when they have the same class and equal properties;
- enum cases are compared by identity;
- objects that refer to themselves, and generators, are equal only to the same instance.

Everything else is compared strictly: `1`, `'1'` and `1.0` are three different values, and arrays must have the same keys in the same order.

## Encrypted and Hidden Fields

`EncryptedCast` produces a fresh ciphertext on every `toArray()`, so `equals()` and `diff()` compare those fields by their decrypted value: two objects holding the same card number are equal. `diff()` still reports a changed encrypted field with its ciphertexts, never the plaintext. The Eloquent cast (`IsEloquentCastable`) uses the same comparison, so saving a model whose data object didn't change doesn't rewrite the column.

This applies to fields cast with `EncryptedCast` itself, at any nesting depth. A custom cast that wraps `EncryptedCast`, or a `#[Computed]` method that returns ciphertext, produces a new value every time and always compares as different.

### Overriding toArray() in a class with encrypted fields

The decrypted values are read from the properties, not from `toArray()`. Once `toArray()` encrypts a field, which `parent::toArray()` does even if your override then drops or masks it, both methods compare the declared properties and don't see what the override changed:

- a key the override adds or renames is not compared: `equals()` can return `true` for objects whose `toArray()` differs only there, and `diff()` never reports the key;
- a value the override changes is compared as the property holds it. With a token masked to `***11`, two different tokens with the same ending are reported by `diff()` as `['***11', '***11']`;
- `diff()` skips an encrypted field the override removes, while `equals()` returns `false` if it differs, unless both outputs are identical.

The Eloquent cast uses the same comparison. To compare a derived value, put it in a [`#[Computed]`](../attributes/computed.md) method instead of an override. To leave an encrypted field out, use [`#[Hidden]`](../attributes/hidden.md). An override that never encrypts, because it doesn't call `parent::toArray()`, is compared by its own output.

`#[Hidden]` fields are not part of `toArray()` and are ignored by both methods.

## Use Cases

```php
// Audit log: record what changed
$before = UserData::fromModel($user);
$user->update($attributes);
$after = UserData::fromModel($user->fresh());

$changes = $before->diff($after);
AuditLog::record($user->id, $changes);
```

```php
// Guard against no-op updates
if ($existing->equals($incoming)) {
    return; // nothing changed
}
$repository->save($incoming);
```
