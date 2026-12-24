<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use JsonSerializable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\InputNormalizer;
use StdOut\SimpleDataObjects\Tests\Fixtures\LedgerEntryData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Level;
use StdOut\SimpleDataObjects\Tests\Fixtures\LevelData;
use StdOut\SimpleDataObjects\Tests\Fixtures\MultiUnionData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NullableData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ObjectDefaultCartData;
use StdOut\SimpleDataObjects\Tests\Fixtures\OrderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Priority;
use StdOut\SimpleDataObjects\Tests\Fixtures\ProfileData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ScalarMembersUnionData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ScalarUnionData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Status;
use StdOut\SimpleDataObjects\Tests\Fixtures\StatusCode;
use StdOut\SimpleDataObjects\Tests\Fixtures\TicketData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;

class HydrationTest extends TestCase
{
    public function test_from_array(): void
    {
        $user = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $this->assertSame('Alice', $user->name);
        $this->assertSame('alice@example.com', $user->email);
        $this->assertNull($user->phone);
    }

    public function test_from_array_with_optional_field(): void
    {
        $user = UserData::from(['name' => 'Bob', 'email' => 'bob@example.com', 'phone' => '+380501234567']);

        $this->assertSame('+380501234567', $user->phone);
    }

    public function test_missing_required_field_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches("/Missing required field 'email'/");

        UserData::from(['name' => 'Alice']);
    }

    public function test_from_stdclass(): void
    {
        $obj = (object) ['name' => 'Alice', 'email' => 'alice@example.com'];
        $user = UserData::from($obj);

        $this->assertSame('Alice', $user->name);
        $this->assertSame('alice@example.com', $user->email);
    }

    public function test_from_arrayable(): void
    {
        $collection = collect(['name' => 'Alice', 'email' => 'alice@example.com']);
        $user = UserData::from($collection);

        $this->assertSame('Alice', $user->name);
    }

    public function test_from_json_serializable(): void
    {
        $serializable = new class implements JsonSerializable
        {
            public function jsonSerialize(): array
            {
                return ['name' => 'Alice', 'email' => 'alice@example.com'];
            }
        };

        $user = UserData::from($serializable);

        $this->assertSame('Alice', $user->name);
    }

    public function test_from_existing_data_object(): void
    {
        $original = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        $copy = UserData::from($original);

        $this->assertSame('Alice', $copy->name);
        $this->assertSame('alice@example.com', $copy->email);
    }

    public function test_invalid_input_type_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches('/Cannot hydrate/');

        UserData::from(42);
    }

    public function test_from_json_string_directly(): void
    {
        $user = UserData::from('{"name":"Alice","email":"alice@example.com"}');

        $this->assertSame('Alice', $user->name);
    }

    public function test_from_invalid_json_string_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches('/Cannot decode JSON/');

        UserData::from('not json at all');
    }

    public function test_json_input_is_decoded_with_a_depth_limit_of_32(): void
    {
        $nested = static fn (int $depth): string => '{"a":'.str_repeat('[', $depth - 1).str_repeat(']', $depth - 1).'}';

        $this->assertCount(1, InputNormalizer::normalize(UserData::class, $nested(31)));

        $this->expectException(DataHydrationException::class);
        InputNormalizer::normalize(UserData::class, $nested(32));
    }

    public function test_from_scalar_json_string_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches('/Cannot decode JSON/');

        UserData::from('"just a string"');
    }

    public function test_from_traversable(): void
    {
        $generator = (static function (): \Generator {
            yield 'name' => 'Alice';
            yield 'email' => 'alice@example.com';
        })();

        $user = UserData::from($generator);

        $this->assertSame('Alice', $user->name);
        $this->assertSame('alice@example.com', $user->email);
    }

    public function test_from_plain_object_uses_public_properties(): void
    {
        $source = new class
        {
            public string $name = 'Alice';

            public string $email = 'alice@example.com';

            private string $secret = 'hidden';
        };

        $user = UserData::from($source);

        $this->assertSame('Alice', $user->name);
        $this->assertSame('alice@example.com', $user->email);
    }

    public function test_from_same_class_instance_is_returned_as_is(): void
    {
        $original = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $this->assertSame($original, UserData::from($original));
    }

    public function test_from_json(): void
    {
        $user = UserData::fromJson('{"name":"Alice","email":"alice@example.com"}');

        $this->assertSame('Alice', $user->name);
        $this->assertSame('alice@example.com', $user->email);
    }

    public function test_from_json_invalid_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches('/Cannot decode JSON/');

        UserData::fromJson('not valid json');
    }

    public function test_from_json_non_array_throws(): void
    {
        $this->expectException(DataHydrationException::class);

        UserData::fromJson('"just a string"');
    }

    public function test_nested_dto_hydrated_from_array(): void
    {
        $profile = ProfileData::from([
            'user' => ['name' => 'Alice', 'email' => 'alice@example.com'],
            'bio' => 'Developer',
        ]);

        $this->assertInstanceOf(UserData::class, $profile->user);
        $this->assertSame('Alice', $profile->user->name);
        $this->assertSame('Developer', $profile->bio);
    }

    public function test_nested_dto_passed_as_instance(): void
    {
        $user = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        $profile = ProfileData::from(['user' => $user, 'bio' => 'Developer']);

        $this->assertSame('Alice', $profile->user->name);
    }

    public function test_enum_hydrated_from_string(): void
    {
        $order = OrderData::from(['id' => 1, 'status' => 'active']);

        $this->assertSame(Status::Active, $order->status);
    }

    public function test_nullable_enum_is_null_when_absent(): void
    {
        $order = OrderData::from(['id' => 1, 'status' => 'active']);

        $this->assertNull($order->previousStatus);
    }

    public function test_nullable_enum_is_null_when_explicitly_null(): void
    {
        $order = OrderData::from(['id' => 1, 'status' => 'active', 'previousStatus' => null]);

        $this->assertNull($order->previousStatus);
    }

    public function test_already_instantiated_enum_passes_through(): void
    {
        $order = OrderData::from(['id' => 1, 'status' => Status::Inactive]);

        $this->assertSame(Status::Inactive, $order->status);
    }

    public function test_from_json_serializable_returning_object(): void
    {
        $serializable = new class implements JsonSerializable
        {
            public function jsonSerialize(): mixed
            {
                return (object) ['name' => 'Alice', 'email' => 'alice@example.com'];
            }
        };

        $user = UserData::from($serializable);

        $this->assertSame('Alice', $user->name);
        $this->assertSame('alice@example.com', $user->email);
    }

    public function test_nullable_property_without_default_resolves_to_null_when_absent(): void
    {
        // NullableData has ?string $optional (no default) — tests the allowsNull hydration path
        $data = NullableData::from(['required' => 'hello']);

        $this->assertSame('hello', $data->required);
        $this->assertNull($data->optional);
    }

    public function test_union_type_resolves_enum_from_reflection_union_type(): void
    {
        // Status|string creates a ReflectionUnionType, covering TypeResolver union type body
        $data = MultiUnionData::from(['status' => 'active']);

        $this->assertSame(Status::Active, $data->status);
    }

    public function test_invalid_enum_value_for_required_field_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches("/Invalid value 'bogus' for field 'status'/");

        OrderData::from(['id' => 1, 'status' => 'bogus']);
    }

    public function test_non_scalar_enum_value_for_required_field_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches("/Invalid value array for field 'status'/");

        OrderData::from(['id' => 1, 'status' => ['nested']]);
    }

    public function test_invalid_enum_value_for_nullable_field_throws(): void
    {
        $this->assertNull(OrderData::from(['id' => 1, 'status' => 'active', 'previousStatus' => null])->previousStatus);
        $this->assertSame(['previousStatus'], array_keys(OrderData::fromResult(['id' => 1, 'status' => 'active', 'previousStatus' => 'bogus'])->errors()));

        $this->expectException(DataHydrationException::class);

        OrderData::from(['id' => 1, 'status' => 'active', 'previousStatus' => 'bogus']);
    }

    public function test_pure_enum_hydrated_from_case_name(): void
    {
        $ticket = TicketData::from(['title' => 'Bug', 'priority' => 'High']);

        $this->assertSame(Priority::High, $ticket->priority);
    }

    public function test_pure_enum_invalid_case_name_throws(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches("/Invalid value 'Urgent' for field 'priority'/");

        TicketData::from(['title' => 'Bug', 'priority' => 'Urgent']);
    }

    public function test_pure_enum_invalid_value_for_nullable_field_throws(): void
    {
        $this->expectException(DataHydrationException::class);

        TicketData::from(['title' => 'Bug', 'priority' => 'Low', 'fallbackPriority' => 'Nope']);
    }

    /** @return iterable<string, array{\Closure(array<string, mixed>): ObjectDefaultCartData}> */
    public static function entryPoints(): iterable
    {
        yield 'from' => [ObjectDefaultCartData::from(...)];
        yield 'fromResult' => [static fn (array $data): ObjectDefaultCartData => ObjectDefaultCartData::fromResult($data)->value()];
        yield 'fromValidatedResult' => [static fn (array $data): ObjectDefaultCartData => ObjectDefaultCartData::fromValidatedResult($data)->value()];
        yield 'fromLazy' => [ObjectDefaultCartData::fromLazy(...)];
    }

    /** @param  \Closure(array<string, mixed>): ObjectDefaultCartData  $hydrate */
    #[DataProvider('entryPoints')]
    public function test_each_instance_gets_its_own_object_default(\Closure $hydrate): void
    {
        $a = $hydrate(['id' => 'a']);
        $b = $hydrate(['id' => 'b']);

        $this->assertNotSame($a->items, $b->items);
        $this->assertNotSame($a->groups[0], $b->groups[0]);
        $this->assertNotSame($a->address, $b->address);
        $this->assertNotSame($a->addresses, $b->addresses);
        $this->assertEquals(new ObjectDefaultCartData('c'), $a->with(id: 'c'));
        $this->assertSame($a->status, $b->status);
    }

    /** @return iterable<string, array{array<string, mixed>, Level|StatusCode}> */
    public static function scalarsOfTheOtherBackingType(): iterable
    {
        yield 'numeric string for an int enum' => [['level' => '2'], Level::High];
        yield 'integral float for an int enum' => [['level' => 2.0], Level::High];
        yield 'int for a string enum' => [['code' => 404], StatusCode::NotFound];
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('scalarsOfTheOtherBackingType')]
    public function test_backed_enum_accepts_a_scalar_of_the_other_type_without_loss(array $input, Level|StatusCode $expected): void
    {
        $data = LevelData::from($input);

        $this->assertSame($expected, $data->level ?? $data->code);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function scalarsNoCaseMatches(): iterable
    {
        yield 'unknown numeric string' => ['level', '3'];
        yield 'non-numeric string for an int enum' => ['level', 'x'];
        yield 'lossy float for an int enum' => ['level', 1.5];
        yield 'bool for an int enum' => ['level', true];
        yield 'unknown int for a string enum' => ['code', 500];
    }

    #[DataProvider('scalarsNoCaseMatches')]
    public function test_backed_enum_reports_a_value_no_case_matches(string $field, mixed $value): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessageMatches("/^Invalid value .+ for field '{$field}'; expected a case of /");

        LevelData::from([$field => $value]);
    }

    public function test_a_value_a_scalar_member_of_the_union_accepts_is_kept_as_it_is(): void
    {
        $data = ScalarUnionData::from(['owner' => 42, 'address' => 'Main St, Kyiv']);

        $this->assertSame([42, 'Main St, Kyiv'], [$data->owner, $data->address]);
        $this->assertSame(42, ScalarUnionData::fromResult(['owner' => 42])->value()->owner);
        $this->assertSame(42, ScalarUnionData::fromLazy(['owner' => 42])->owner);
        $this->assertSame(42, ScalarUnionData::from(['owner' => ['name' => 'A', 'email' => 'a@x']])->with(owner: 42)->owner);
    }

    public function test_a_value_no_scalar_member_accepts_is_still_hydrated_into_the_class(): void
    {
        $this->assertInstanceOf(UserData::class, ScalarUnionData::from(['owner' => ['name' => 'A', 'email' => 'a@x']])->owner);
        $this->assertSame(['owner.$input'], array_keys(ScalarUnionData::fromResult(['owner' => '42'])->errors()));
    }

    public function test_an_enum_union_keeps_a_scalar_that_matches_no_case(): void
    {
        $this->assertSame(Status::Active, MultiUnionData::from(['status' => 'active'])->status);
        $this->assertSame('archived', MultiUnionData::from(['status' => 'archived'])->status);
    }

    public function test_each_scalar_union_member_keeps_only_the_values_it_accepts(): void
    {
        $data = ScalarMembersUnionData::from(['amount' => 5, 'flag' => false, 'on' => true, 'off' => false]);

        $this->assertSame([5.0, false, true, false], [$data->amount, $data->flag, $data->on, $data->off]);
        $this->assertSame(
            ['amount.$input', 'flag.$input', 'on', 'off'],
            array_keys(ScalarMembersUnionData::fromResult(['amount' => '5', 'flag' => 1, 'on' => false, 'off' => true])->errors()),
        );
    }

    public function test_a_string_property_keeps_every_digit_of_a_big_json_integer(): void
    {
        $entry = LedgerEntryData::from('{"reference":12345678901234567890}');
        $child = LedgerEntryData::from(['reference' => 'child', 'parent' => '{"reference":12345678901234567890}']);

        $this->assertSame('12345678901234567890', $entry->reference);
        $this->assertSame('12345678901234567890', $child->parent?->reference);
    }

    public function test_an_int_property_rejects_a_big_json_integer(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessage("Invalid value for field 'sequence': Cannot convert string to int without loss.");

        LedgerEntryData::from('{"reference":"r","sequence":12345678901234567890}');
    }

    public function test_other_json_numbers_hydrate_as_before(): void
    {
        $big = LedgerEntryData::from('{"reference":1,"sequence":9223372036854775807,"amount":12345678901234567890}');
        $ordinary = LedgerEntryData::from('{"reference":"r","sequence":42,"amount":1.5}');

        $this->assertSame(['1', PHP_INT_MAX, 12345678901234567890.0], [$big->reference, $big->sequence, $big->amount]);
        $this->assertSame([42, 1.5], [$ordinary->sequence, $ordinary->amount]);
    }
}
