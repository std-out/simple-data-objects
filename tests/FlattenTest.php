<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Tests\Fixtures\AddressData;
use StdOut\SimpleDataObjects\Tests\Fixtures\DefaultedFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NullableFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PersonData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PipedFlattenData;

class FlattenTest extends TestCase
{
    private function person(): PersonData
    {
        return PersonData::from([
            'name' => 'Alice',
            'street' => '123 Main St',
            'city' => 'Kyiv',
        ]);
    }

    public function test_from_hydrates_nested_from_flat_input(): void
    {
        $person = $this->person();

        $this->assertSame('Alice', $person->name);
        $this->assertInstanceOf(AddressData::class, $person->address);
        $this->assertSame('123 Main St', $person->address->street);
        $this->assertSame('Kyiv', $person->address->city);
    }

    public function test_to_array_merges_nested_fields(): void
    {
        $arr = $this->person()->toArray();

        $this->assertSame('Alice', $arr['name']);
        $this->assertSame('123 Main St', $arr['street']);
        $this->assertSame('Kyiv', $arr['city']);
        $this->assertArrayNotHasKey('address', $arr);
    }

    public function test_round_trip_from_to_array(): void
    {
        $original = $this->person();
        $arr = $original->toArray();
        $restored = PersonData::from($arr);

        $this->assertTrue($original->equals($restored));
    }

    public function test_optional_nested_field_passes_through(): void
    {
        $person = PersonData::from([
            'name' => 'Alice',
            'street' => '123 Main St',
            'city' => 'Kyiv',
            'zip' => '01001',
        ]);

        $this->assertSame('01001', $person->address->zip);
        $arr = $person->toArray();
        $this->assertSame('01001', $arr['zip']);
    }

    public function test_with_preserves_flatten_structure(): void
    {
        $person = $this->person();
        $updated = $person->with(name: 'Bob');

        $this->assertSame('Bob', $updated->name);
        $this->assertSame('123 Main St', $updated->address->street);
        $arr = $updated->toArray();
        $this->assertArrayNotHasKey('address', $arr);
        $this->assertSame('123 Main St', $arr['street']);
    }

    public function test_a_null_flattened_value_writes_no_key_and_reads_back_as_null(): void
    {
        $data = new NullableFlattenData('Alice');

        $this->assertSame(['name' => 'Alice'], $data->toArray());
        $this->assertNull(NullableFlattenData::from($data->toArray())->address);
        $this->assertNull(NullableFlattenData::fromResult(['name' => 'Alice'])->value()->address);
        $this->assertNull(NullableFlattenData::fromLazy(['name' => 'Alice'])->address);
    }

    public function test_a_present_nullable_flattened_value_still_round_trips(): void
    {
        $data = NullableFlattenData::from(['name' => 'Alice', 'street' => 'Main St', 'city' => 'Kyiv']);

        $this->assertEquals($data, NullableFlattenData::from($data->toArray()));
        $this->assertArrayHasKey('city', NullableFlattenData::fromResult(['name' => 'Alice', 'street' => 'Main St'])->errors());
    }

    public function test_an_absent_defaulted_flattened_value_takes_its_default(): void
    {
        $this->assertSame('Kyiv', DefaultedFlattenData::from(['name' => 'Alice'])->address->city);
        $this->assertSame('Kyiv', DefaultedFlattenData::fromResult(['name' => 'Alice'])->value()->address->city);
    }

    public function test_from_result_runs_the_pipes_of_a_flattened_property(): void
    {
        $input = ['name' => 'alice', 'email' => 'a@example.com'];

        $this->assertSame('ALICE', PipedFlattenData::from($input)->user->name);
        $this->assertSame('ALICE', PipedFlattenData::fromResult($input)->value()->user->name);
    }

    public function test_from_result_reports_a_failing_flattened_pipe_under_the_property(): void
    {
        $errors = PipedFlattenData::fromResult(['name' => 'alice', 'email' => 'a@example.com', 'street' => 'Main St', 'city' => 'Kyiv'])->errors();

        $this->assertSame(["Invalid value for field 'address': value pipe exploded"], array_values($errors));
        $this->assertSame(['address'], array_keys($errors));
    }
}
