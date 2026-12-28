<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Support\SchemaNames;
use StdOut\SimpleDataObjects\Support\TypeScriptGenerator;
use StdOut\SimpleDataObjects\Tests\Fixtures\Billing\ItemData as BillingItemData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SameNameItemData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SameNameItemsData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Shipping\ItemData as ShippingItemData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;

class SchemaNamesTest extends TestCase
{
    public function test_json_schema_tells_classes_with_the_same_short_name_apart(): void
    {
        $schema = SameNameItemsData::jsonSchema();

        $this->assertSame(['Billing_ItemData', 'Shipping_ItemData', 'UserData'], array_keys($schema['$defs']));
        $this->assertSame(['price' => ['type' => 'number']], $schema['$defs']['Billing_ItemData']['properties']);
        $this->assertSame(['weight' => ['type' => 'integer']], $schema['$defs']['Shipping_ItemData']['properties']);
        $this->assertSame([
            'billed' => ['$ref' => '#/$defs/Billing_ItemData'],
            'shipped' => ['type' => 'array', 'items' => ['$ref' => '#/$defs/Shipping_ItemData']],
            'owner' => ['$ref' => '#/$defs/UserData'],
        ], $schema['properties']);
    }

    public function test_typescript_tells_classes_with_the_same_short_name_apart(): void
    {
        $output = TypeScriptGenerator::generate([BillingItemData::class, SameNameItemsData::class, ShippingItemData::class, UserData::class]);

        $this->assertStringStartsWith(<<<'TS'
            export interface Billing_ItemData {
              price: number;
            }

            export interface SameNameItemsData {
              billed: Billing_ItemData;
              shipped: Shipping_ItemData[];
              owner: UserData;
            }

            export interface Shipping_ItemData {
              weight: number;
            }

            export interface UserData {

            TS, $output);
    }

    public function test_a_referenced_class_outside_the_list_is_told_apart_too(): void
    {
        $output = TypeScriptGenerator::generate([ShippingItemData::class, SameNameItemsData::class]);

        $this->assertStringContainsString('export interface Shipping_ItemData {', $output);
        $this->assertStringContainsString('  billed: Billing_ItemData;', $output);
    }

    public function test_discriminator_targets_with_the_same_short_name_are_told_apart(): void
    {
        $this->assertSame(
            ['oneOf' => [['$ref' => '#/$defs/SameNameItem_ItemData'], ['$ref' => '#/$defs/Heavy_ItemData']]],
            array_diff_key(SameNameItemData::jsonSchema(), ['$defs' => true]),
        );
        $this->assertSame("export type SameNameItemData = SameNameItem_ItemData | Heavy_ItemData;\n\n", TypeScriptGenerator::generate([SameNameItemData::class]));
    }

    public function test_names_grow_only_until_they_are_unique(): void
    {
        $this->assertSame([
            'App\Shop\Order' => 'Order',
            'App\Shop\Item' => 'App_Shop_Item',
            'Api\Shop\Item' => 'Api_Shop_Item',
            'Api\Cart\Item' => 'Cart_Item',
        ], SchemaNames::unique(['App\Shop\Order', 'App\Shop\Item', 'App\Shop\Item', 'Api\Shop\Item', 'Api\Cart\Item']));
    }

    public function test_a_longer_name_never_takes_the_name_of_another_class(): void
    {
        $this->assertSame([
            'Item' => 'Item_2',
            'A\Item' => 'A_Item',
            'B\Item' => 'B_Item_3',
            'C\B_Item' => 'B_Item',
        ], SchemaNames::unique(['Item', 'A\Item', 'B\Item', 'C\B_Item']));
        $this->assertSame([
            'X\Row' => 'Row',
            'A_B\C' => 'A_B_C',
            'A\B_C' => 'B_C',
            'A\B\C' => 'A_B_C_4',
        ], SchemaNames::unique(['X\Row', 'A_B\C', 'A\B_C', 'A\B\C']));
    }

    public function test_only_references_to_data_classes_are_renamed(): void
    {
        $schema = [
            'enum' => ['#/$defs/App\Item'],
            'title' => '#/$defs/App\Item',
            'oneOf' => [['$ref' => '#/$defs/App\Item'], ['$ref' => '#/$defs/Custom'], ['$ref' => 'https://example.com/App\Item']],
        ];

        $this->assertSame(
            ['oneOf' => [['$ref' => '#/$defs/App_Item'], ['$ref' => '#/$defs/Custom'], ['$ref' => 'https://example.com/App\Item']]] + $schema,
            array_replace(['oneOf' => []], SchemaNames::rename($schema, ['App\Item' => 'App_Item'])),
        );
    }
}
