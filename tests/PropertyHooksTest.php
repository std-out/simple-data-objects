<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Support\TypeScriptGenerator;
use StdOut\SimpleDataObjects\Tests\Fixtures\HookedPropertiesData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VirtualConstructorlessData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VirtualFlattenHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VirtualNestedData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VirtualOnlyExtraData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VirtualPropertyData;

class PropertyHooksTest extends TestCase
{
    private const array INPUT = ['first' => 'Ada', 'last' => 'Lovelace'];

    private const array OUTPUT = [
        'first' => 'Ada',
        'last' => 'Lovelace',
        'full_name' => 'Ada Lovelace',
        'contact' => ['name' => 'Ada Lovelace', 'email' => 'team@example.com', 'phone' => null],
        'note' => null,
    ];

    protected function setUp(): void
    {
        MetadataRegistry::flush();
    }

    public function test_every_factory_leaves_a_get_only_virtual_property_out(): void
    {
        $this->assertSame(self::OUTPUT, VirtualPropertyData::from(self::INPUT)->toArray());
        $this->assertSame(self::OUTPUT, VirtualPropertyData::fromLazy(self::INPUT)->toArray());
        $this->assertSame(self::OUTPUT, VirtualPropertyData::fromResult(self::INPUT)->value()->toArray());
        $this->assertSame(self::OUTPUT, VirtualPropertyData::fromValidated(self::INPUT)->toArray());
        $this->assertSame(self::OUTPUT, VirtualPropertyData::fromValidatedResult(self::INPUT)->value()->toArray());
    }

    public function test_the_output_can_be_read_back_and_its_virtual_values_are_ignored(): void
    {
        $output = ['full_name' => 'Someone Else', 'contact' => 'not a user'] + self::OUTPUT;

        $this->assertSame(self::OUTPUT, VirtualPropertyData::from($output)->toArray());
        $this->assertSame(self::OUTPUT, VirtualPropertyData::fromResult($output)->value()->toArray());
        $this->assertSame(self::OUTPUT, VirtualPropertyData::fromValidated($output)->toArray());

        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessage("Unknown key ['fullName']");

        VirtualPropertyData::from(['fullName' => 'x'] + self::INPUT);
    }

    public function test_with_recomputes_a_virtual_property_and_does_not_accept_it(): void
    {
        $data = VirtualPropertyData::from(self::INPUT);

        $this->assertSame('Ada Byron', $data->with(last: 'Byron')->toArray()['full_name']);
        $this->assertSame('kept', $data->with(note: 'kept')->with(first: 'Eva')->note);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown property [fullName] for '.VirtualPropertyData::class.'::with().');

        $data->with(fullName: 'x');
    }

    public function test_a_virtual_property_has_no_rules_and_keeps_its_schema(): void
    {
        $this->assertSame(['first', 'last', 'note'], array_keys(MetadataRegistry::get(VirtualPropertyData::class)->validationRules));
        $this->assertSame(['type' => 'string'], VirtualPropertyData::jsonSchema()['properties']['full_name']);
        $this->assertStringContainsString("  full_name: string;\n  contact: UserData;\n", TypeScriptGenerator::generate([VirtualPropertyData::class]));
    }

    public function test_a_virtual_nested_object_in_the_input_is_not_validated(): void
    {
        $user = ['name' => 'Ada', 'email' => 'ada@example.com'];

        $this->assertSame('Ada', VirtualNestedData::fromValidated(['user' => $user, 'copy' => ['email' => 'broken']])->copy->name);
        $this->assertSame('Ada', VirtualNestedData::fromValidated(['user' => (static fn () => yield from $user)()])->user->name);
        $this->assertSame(['user.email'], array_keys(VirtualNestedData::fromValidatedResult(['user' => ['email' => 'broken'] + $user])->errors()));
    }

    public function test_a_flattened_virtual_property_is_merged_and_does_not_mark_its_holder_present(): void
    {
        $address = ['street' => 'Main', 'city' => 'Kyiv', 'zip' => null];

        $this->assertSame($address, VirtualOnlyExtraData::from(['street' => 'Main'])->toArray());
        $this->assertSame($address, VirtualOnlyExtraData::fromLazy(['street' => 'Main'])->toArray());
        $this->assertNull(VirtualFlattenHolderData::from(['city' => 'Lviv'])->detail);
        $this->assertSame($address, VirtualFlattenHolderData::from(['city' => 'Lviv', 'street' => 'Main'])->detail?->toArray());
        $this->assertFalse(MetadataRegistry::get(VirtualOnlyExtraData::class)->hasExtraProperties);
    }

    public function test_a_class_without_a_constructor_computes_its_virtual_property(): void
    {
        $output = ['total' => 10, 'price' => 5, 'quantity' => 2];

        $this->assertSame($output, VirtualConstructorlessData::from(['price' => '5', 'quantity' => 2, 'total' => 99])->toArray());
        $this->assertSame($output, VirtualConstructorlessData::fromResult(['price' => 5, 'quantity' => 2, 'total' => 'x'])->value()->toArray());
        $this->assertSame(15, VirtualConstructorlessData::from($output)->with(quantity: 3)->total);
    }

    public function test_lazy_xml_does_not_read_a_virtual_property(): void
    {
        $xml = 'data://text/plain,'.rawurlencode('<rows><row><price>5</price><quantity>2</quantity><total>99</total></row></rows>');

        $this->assertSame([10], VirtualConstructorlessData::lazyXml($xml, 'rows/row')->map(static fn (VirtualConstructorlessData $data): int => $data->total)->all());
    }

    public function test_backed_and_settable_properties_are_hydrated_through_their_hooks(): void
    {
        $data = HookedPropertiesData::from(['fahrenheit' => 212, 'name' => 'bob', 'code' => 'x1', 'password' => 'abc']);

        $this->assertSame('cba', $data->secret());
        $this->assertEqualsWithDelta(212.0, $data->fahrenheit, 0.0001);
        $this->assertSame(['fahrenheit', 'name', 'code'], array_keys($data->toArray()));
        $this->assertSame(['Bob', 'X1'], [$data->toArray()['name'], $data->toArray()['code']]);
        $this->assertSame(['fahrenheit', 'name', 'code'], array_keys(HookedPropertiesData::jsonSchema()['properties']));
        $this->assertSame('fed', $data->with(password: 'def')->secret());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no property holds the value of "password"');

        $data->with(name: 'al');
    }
}
