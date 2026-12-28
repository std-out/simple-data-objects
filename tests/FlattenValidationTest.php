<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\DistinctItemData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatAliasedHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatAliasedOuterData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatDiscriminatedHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatDistinctHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatNestedHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatNullableHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatNullableOuterData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatNullableSharedKeyData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatRequiredCodeHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatRequiredNestedHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatSharedKeyData;
use StdOut\SimpleDataObjects\Tests\Fixtures\FlatTransformedHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\InferredDefaultedFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NestedRulesNameData;

class FlattenValidationTest extends TestCase
{
    /** @return iterable<string, array{class-string<BaseData>, array<string, mixed>, list<string>}> */
    public static function invalid(): iterable
    {
        $contact = ['name' => 'Al', 'email' => 'a@example.com'];
        $short = ['name' => 'ab'];
        $valid = ['name' => 'Alice'];

        yield 'missing' => [FlatAliasedHolderData::class, ['name' => 'Al'], ['email']];
        yield 'primary name' => [FlatAliasedHolderData::class, ['email' => 'nope'] + $contact, ['email']];
        yield 'alias' => [FlatAliasedHolderData::class, ['name' => 'Al', 'e_mail' => 'nope'], ['e_mail']];
        yield 'alias with a dot' => [FlatAliasedHolderData::class, ['name' => 'Al', 'contact.mail' => 'nope'], ['contact.mail']];
        yield 'type rule under an alias' => [FlatAliasedHolderData::class, ['age' => 'x', 'unit' => 'y'] + $contact, ['age']];
        yield 'rule that refers to an aliased field' => [FlatAliasedHolderData::class, ['age' => 3] + $contact, ['unit']];
        yield 'flattened twice and in a collection' => [
            FlatAliasedOuterData::class,
            ['name' => 'Al', 'e_mail' => 'nope', 'others' => [$contact, ['name' => 'A', 'e_mail' => 'nope'], ['name' => 'Al', 'email' => 'nope']]],
            ['e_mail', 'others.1.name', 'others.1.e_mail', 'others.2.email'],
        ];
        yield 'transformed keys' => [FlatTransformedHolderData::class, ['zip_code' => '1', 'country_code' => 'UKR'], ['zip_code', 'country_code']];
        yield 'transformed keys and an output name' => [FlatTransformedHolderData::class, ['zip_code' => '12345', 'country' => 'UKR'], ['country']];
        yield 'nullable and defaulted nested values' => [
            FlatNestedHolderData::class,
            ['owner' => $short, 'reviewer' => $short, 'people' => [$valid, $short]],
            ['owner.name', 'reviewer.name', 'people.1.name'],
        ];
        yield 'nullable nested values under an alias' => [FlatNestedHolderData::class, ['holder' => $short, 'members' => [$short]], ['holder.name', 'members.0.name']];
        yield 'nullable nested value as JSON' => [FlatNestedHolderData::class, ['owner' => '{"name":"ab"}'], ['owner.name']];
        yield 'required nested values under an alias' => [FlatRequiredNestedHolderData::class, ['holder' => $short, 'members' => [$valid, $short]], ['holder.name', 'members.1.name']];
        yield 'alias that the parent reads too' => [FlatSharedKeyData::class, ['e_mail' => 'nope.com'], ['e_mail']];
        yield 'parent rules of a shared key' => [FlatSharedKeyData::class, ['e_mail' => 'a@example.org'], ['e_mail']];
        yield 'primary name that the parent reads too' => [FlatSharedKeyData::class, ['e_mail' => 'a@example.com', 'age' => 'x', 'unit' => 'y'], ['age']];
        yield 'discriminated class' => [FlatDiscriminatedHolderData::class, ['type' => 'card', 'amount' => 1, 'last4' => '1'], ['last4']];
        yield 'distinct under an alias' => [FlatDistinctHolderData::class, ['rows' => [['sku' => 'a'], ['sku' => 'a']]], ['rows.0.sku', 'rows.1.sku']];
        yield 'shared keys in a collection' => [
            FlatDistinctHolderData::class,
            ['items' => [], 'contacts' => [['e_mail' => 'a@example.org'], ['e_mail' => 'nope.com'], ['e_mail' => 'a@example.com', 'age' => 'x', 'unit' => 'y']]],
            ['contacts.0.e_mail', 'contacts.1.e_mail', 'contacts.2.age'],
        ];
        yield 'nullable, primary name' => [FlatNullableHolderData::class, ['name' => 'Al', 'email' => 'nope'], ['email']];
        yield 'nullable, alias' => [FlatNullableHolderData::class, ['name' => 'Al', 'e_mail' => 'nope'], ['e_mail']];
        yield 'nullable, one key makes the others required' => [FlatNullableHolderData::class, ['name' => 'Al', 'unit' => 'y'], ['email']];
        yield 'nullable, key sent as null' => [FlatNullableHolderData::class, ['name' => 'Al', 'email' => null], ['email']];
        yield 'defaulted' => [InferredDefaultedFlattenData::class, ['name' => 'Al', 'zip' => '0100100'], ['street', 'zip']];
        yield 'nullable inside nullable' => [FlatNullableOuterData::class, ['name' => 'A', 'e_mail' => 'nope'], ['name', 'e_mail']];
        yield 'nullable, nested values' => [FlatNullableOuterData::class, ['holder' => $short, 'members' => [$short]], ['holder.name', 'members.0.name']];
        yield 'nullable, discriminated' => [FlatNullableOuterData::class, ['type' => 'card', 'amount' => 1, 'last4' => '1'], ['last4']];
        yield 'nullable in a collection' => [
            FlatNullableOuterData::class,
            ['others' => [['name' => 'Al'], ['name' => 'Al', 'e_mail' => 'nope'], ['name' => 'Al', 'age' => 3, 'unit' => 'y']]],
            ['others.1.e_mail', 'others.2.email'],
        ];
        yield 'nullable, rules of a shared key are combined' => [FlatNullableSharedKeyData::class, ['email' => 'nope.org'], ['email']];
        yield 'nullable, required wins over the sometimes of the parent' => [FlatNullableSharedKeyData::class, ['unit' => 'y'], ['email']];
        yield 'nullable, required of the parent wins over sometimes' => [FlatRequiredCodeHolderData::class, ['label' => 'x'], ['code']];
        yield 'nullable, both classes check a sent key' => [FlatRequiredCodeHolderData::class, ['code' => 'ab'], ['code']];
        yield 'nullable, alias when the parent reads the primary name' => [FlatNullableSharedKeyData::class, ['e_mail' => 'nope'], ['e_mail']];
    }

    /**
     * @param  class-string<BaseData>  $class
     * @param  array<string, mixed>  $input
     * @param  list<string>  $expected
     */
    #[DataProvider('invalid')]
    public function test_errors_use_the_keys_of_the_input_with_or_without_objects(string $class, array $input, array $expected): void
    {
        foreach ([$input, $input + ['unrelated' => new \stdClass]] as $data) {
            foreach (['validate', 'fromValidated'] as $method) {
                try {
                    $class::$method($data);
                    $this->fail('Expected a ValidationException.');
                } catch (ValidationException $e) {
                    $this->assertEqualsCanonicalizing($expected, array_keys($e->errors()));
                }
            }

            $this->assertSame([], array_diff($expected, array_keys($class::fromValidatedResult($data)->errors())));
        }
    }

    /** @return iterable<string, array{class-string<BaseData>, array<string, mixed>}> */
    public static function valid(): iterable
    {
        $valid = ['name' => 'Alice'];

        yield 'alias' => [FlatAliasedHolderData::class, ['name' => 'Al', 'e_mail' => 'a@example.com', 'age' => 3, 'unit' => 'years']];
        yield 'primary name wins over an alias' => [FlatAliasedHolderData::class, ['name' => 'Al', 'email' => 'a@example.com', 'e_mail' => 'nope']];
        yield 'flattened twice and in a collection' => [FlatAliasedOuterData::class, ['name' => 'Al', 'e_mail' => 'a@example.com', 'others' => [['name' => 'Al', 'contact.mail' => 'a@example.com']]]];
        yield 'output name' => [FlatTransformedHolderData::class, ['zip_code' => '12345', 'country' => 'UA']];
        yield 'absent nested values' => [FlatNestedHolderData::class, ['owner' => null]];
        yield 'nested values under an alias' => [FlatRequiredNestedHolderData::class, ['holder' => $valid, 'members' => [$valid]]];
        yield 'shared keys' => [FlatSharedKeyData::class, ['e_mail' => 'a@example.com', 'age' => 3, 'unit' => 'years']];
        yield 'discriminated class' => [FlatDiscriminatedHolderData::class, ['type' => 'card', 'amount' => 1, 'last4' => '1234']];
        yield 'absent nullable' => [FlatNullableHolderData::class, ['name' => 'Al']];
        yield 'absent nullable, its own name is not a key' => [FlatNullableHolderData::class, ['name' => 'Al', 'contact' => ['email' => 'nope']]];
        yield 'present nullable' => [FlatNullableHolderData::class, ['name' => 'Al', 'e_mail' => 'a@example.com']];
        yield 'absent defaulted' => [InferredDefaultedFlattenData::class, ['name' => 'Al']];
        yield 'present defaulted' => [InferredDefaultedFlattenData::class, ['name' => 'Al', 'street' => 'Side', 'zip' => '02002']];
        yield 'absent nullable inside absent nullable' => [FlatNullableOuterData::class, []];
        yield 'present nullable that is discriminated' => [FlatNullableOuterData::class, ['type' => 'card', 'amount' => 1, 'last4' => '1234']];
        yield 'absent nullable next to shared keys' => [FlatNullableSharedKeyData::class, []];
        yield 'alias of a nullable when the parent reads the primary name' => [FlatNullableSharedKeyData::class, ['e_mail' => 'a@example.org']];
    }

    /**
     * @param  class-string<BaseData>  $class
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('valid')]
    public function test_input_that_hydration_reads_is_accepted(string $class, array $input): void
    {
        foreach ([$input, $input + ['unrelated' => new \stdClass]] as $data) {
            $class::validate($data);

            $this->assertEquals($class::from($input), $class::fromValidated($data));
            $this->assertTrue($class::fromValidatedResult($data)->ok());
        }
    }

    public function test_instances_and_iterators_under_an_alias_reach_hydration(): void
    {
        $name = new NestedRulesNameData('ab');
        $members = static function () use ($name): \Generator {
            yield $name;
            yield ['name' => 'Alice'];
        };

        $team = FlatRequiredNestedHolderData::fromValidated(['holder' => $name, 'members' => $members()])->team;

        $this->assertSame([$name, $name, 'Alice'], [$team->owner, $team->people[0], $team->people[1]?->name]);
        $this->assertSame($name, FlatNestedHolderData::fromValidatedResult(['holder' => $name])->value()->team->owner);
    }

    public function test_distinct_items_under_an_alias_are_compared_next_to_instances(): void
    {
        $item = new DistinctItemData('a');
        $child = static fn (mixed ...$rows): array => ['rows' => $rows];

        $data = FlatDistinctHolderData::fromValidated($child($item, ['sku' => 'b']) + ['children' => [$child($item, ['sku' => 'c'])]]);

        $this->assertSame([$item, $item], [$data->list->items[0], $data->children[0]?->list->items[0]]);

        $errors = FlatDistinctHolderData::fromValidatedResult(['items' => [], 'children' => [$child($item, ['sku' => 'b'], ['sku' => 'b'])]])->errors();

        $this->assertCount(2, $errors);
        $this->assertSame('a', $item->sku);
    }

    public function test_rules_of_a_shared_key_are_combined(): void
    {
        [, $rules] = MetadataRegistry::get(FlatSharedKeyData::class)->validationInput(['e_mail' => 'a@example.com']);

        $this->assertEqualsCanonicalizing(['required', 'ends_with:.com', 'email:rfc'], $rules['e_mail']);
        $this->assertArrayNotHasKey('email', $rules);
    }
}
