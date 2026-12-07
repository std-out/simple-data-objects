<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\AliasedNestedRulesData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NestedRulesNameData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NestedRulesParentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NestedRulesTreeData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NestedWithoutRulesData;
use StdOut\SimpleDataObjects\Tests\Fixtures\OrderWithPaymentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;

class NestedRulesTest extends TestCase
{
    protected function setUp(): void
    {
        MetadataRegistry::flush();
    }

    public function test_rules_of_a_required_nested_class_are_part_of_the_parent_rules(): void
    {
        $rules = MetadataRegistry::get(NestedRulesParentData::class)->validationRules;

        $this->assertSame(['required', 'string', 'min:5'], $rules['required.name']);
        $this->assertSame(['required', 'string', 'min:5'], $rules['items.*.name']);
        $this->assertArrayNotHasKey('nullable.name', $rules);
        $this->assertArrayNotHasKey('optional.name', $rules);
        $this->assertArrayNotHasKey('nullableItems.*.name', $rules);
        $this->assertArrayNotHasKey('defaulted.name', $rules);
    }

    public function test_only_classes_with_nested_data_cascade(): void
    {
        $this->assertTrue(MetadataRegistry::get(NestedRulesParentData::class)->cascadesNestedRules);
        $this->assertFalse(MetadataRegistry::get(UserData::class)->cascadesNestedRules);
    }

    public function test_absent_or_null_optional_nested_values_are_not_validated(): void
    {
        $data = NestedRulesParentData::fromValidated([
            'required' => ['name' => 'Alice'],
            'items' => [],
            'nullable' => null,
        ]);

        $this->assertNull($data->nullable);
        $this->assertNull($data->nullableItems);
        $this->assertSame('Alice', $data->defaulted->name);
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function invalidNestedInput(): iterable
    {
        $valid = ['required' => ['name' => 'Alice'], 'items' => []];

        yield 'required' => [['required' => ['name' => 'ab'], 'items' => []], ['required.name']];
        yield 'collection item' => [[...$valid, 'items' => [['name' => 'Alice'], ['name' => 'ab']]], ['items.1.name']];
        yield 'present nullable' => [[...$valid, 'nullable' => ['name' => 'ab']], ['nullable.name']];
        yield 'present optional' => [[...$valid, 'optional' => []], ['optional.name']];
        yield 'present defaulted' => [[...$valid, 'defaulted' => ['name' => 'ab']], ['defaulted.name']];
        yield 'present nullable collection item' => [[...$valid, 'nullableItems' => [['name' => 'ab']]], ['nullableItems.0.name']];
        yield 'nested value as JSON' => [[...$valid, 'nullable' => '{"name":"ab"}'], ['nullable.name']];
        yield 'nested value as stdClass' => [[...$valid, 'nullable' => (object) ['name' => 'ab']], ['nullable.name']];
        yield 'nested value as Arrayable' => [[...$valid, 'defaulted' => collect(['name' => 'ab'])], ['defaulted.name']];
        yield 'collection item as JSON' => [[...$valid, 'nullableItems' => ['{"name":"ab"}']], ['nullableItems.0.name']];
        yield 'collection item as stdClass' => [[...$valid, 'items' => [(object) ['name' => 'ab']]], ['items.0.name']];
        yield 'collection as Traversable' => [[...$valid, 'nullableItems' => new \ArrayIterator([['name' => 'ab']])], ['nullableItems.0.name']];
    }

    public function test_nested_values_in_other_input_forms_pass_when_valid(): void
    {
        $data = NestedRulesParentData::fromValidated([
            'required' => '{"name":"Alice"}',
            'items' => new \ArrayIterator(['{"name":"Alice"}']),
            'nullable' => (object) ['name' => 'Alice'],
        ]);

        $this->assertSame(['Alice', 'Alice', 'Alice'], [$data->required->name, $data->items[0]?->name, $data->nullable?->name]);
    }

    public function test_a_nested_instance_is_used_as_built(): void
    {
        $instance = new NestedRulesNameData('ab');

        $data = NestedRulesParentData::fromValidated(['required' => ['name' => 'Alice'], 'items' => [], 'nullable' => $instance]);

        $this->assertSame($instance, $data->nullable);
    }

    public function test_nested_input_hydration_cannot_read_is_left_to_hydration(): void
    {
        $this->expectException(DataHydrationException::class);

        NestedRulesParentData::fromValidated(['required' => ['name' => 'Alice'], 'items' => [], 'nullable' => '{oops']);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $errorKeys
     */
    #[DataProvider('invalidNestedInput')]
    public function test_nested_rules_apply_without_infer_rules(array $input, array $errorKeys): void
    {
        try {
            NestedRulesParentData::fromValidated($input);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame($errorKeys, array_keys($e->errors()));
        }

        $this->assertSame($errorKeys, array_keys(NestedRulesParentData::fromValidatedResult($input)->errors()));
    }

    public function test_nested_rules_apply_at_every_depth_of_a_self_referential_class(): void
    {
        $input = ['name' => 'leaf', 'parent' => ['name' => 'mid', 'parent' => ['name' => 'r']]];

        try {
            NestedRulesTreeData::validate($input);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(['parent.parent.name'], array_keys($e->errors()));
        }
    }

    public function test_nested_discriminated_value_is_validated_against_the_concrete_class_rules(): void
    {
        try {
            OrderWithPaymentData::fromValidated(['id' => 'o-1', 'payment' => ['type' => 'card', 'amount' => 1, 'last4' => '1']]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(['payment.last4'], array_keys($e->errors()));
        }
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function nestedValuesUnderAnAlias(): iterable
    {
        $valid = [
            'payment_method' => ['type' => 'card', 'amount' => 1, 'last4' => '1234'],
            'holder_in' => [],
            'holders_in' => [],
        ];

        yield 'discriminated value under its PHP name' => [
            ['paymentMethod' => ['type' => 'card', 'amount' => 1, 'last4' => '1']] + array_diff_key($valid, ['payment_method' => true]),
            'payment_method.last4',
        ];
        yield 'class with only presence-dependent rules under its PHP name' => [
            ['holder' => ['leaf' => ['name' => 'Al']]] + array_diff_key($valid, ['holder_in' => true]),
            'holder_in.leaf.name',
        ];
        yield 'collection of such classes under its PHP name' => [
            ['holders' => [['leaf' => ['name' => 'Al']]]] + array_diff_key($valid, ['holders_in' => true]),
            'holders_in.0.leaf.name',
        ];
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('nestedValuesUnderAnAlias')]
    public function test_nested_rules_apply_when_the_value_arrives_under_an_alias(array $input, string $errorKey): void
    {
        try {
            AliasedNestedRulesData::fromValidated($input);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame([$errorKey], array_keys($e->errors()));
        }
    }

    public function test_valid_nested_values_under_an_alias_pass(): void
    {
        $data = AliasedNestedRulesData::fromValidated([
            'paymentMethod' => ['type' => 'card', 'amount' => 1, 'last4' => '1234'],
            'holder' => ['leaf' => ['name' => 'Alice']],
            'holders' => [['leaf' => ['name' => 'Alice']]],
        ]);

        $this->assertSame('1234', $data->paymentMethod->last4);
        $this->assertSame('Alice', $data->holder->leaf?->name);
        $this->assertCount(1, $data->holders);
    }

    public function test_nested_classes_without_rules_skip_validation(): void
    {
        $input = ['user' => ['name' => 'Alice', 'email' => 'alice@example.com']];

        NestedWithoutRulesData::validate($input);

        $this->assertSame('Alice', NestedWithoutRulesData::fromValidated($input)->user->name);
        $this->assertTrue(NestedWithoutRulesData::fromValidatedResult($input)->ok());
    }

    public function test_validate_on_a_class_without_rules_ignores_input_it_could_not_normalize(): void
    {
        UserData::validate(42);

        $this->addToAssertionCount(1);
    }
}
