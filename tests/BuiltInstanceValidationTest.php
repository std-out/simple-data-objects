<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Support\BuiltValue;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\BuiltBatchData;
use StdOut\SimpleDataObjects\Tests\Fixtures\BuiltFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\BuiltLineData;
use StdOut\SimpleDataObjects\Tests\Fixtures\BuiltOrderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\BuiltShipmentHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\DistinctBatchData;
use StdOut\SimpleDataObjects\Tests\Fixtures\DistinctCollectionData;
use StdOut\SimpleDataObjects\Tests\Fixtures\DistinctItemData;
use StdOut\SimpleDataObjects\Tests\Fixtures\DottedCollectionData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UncompilableRuleData;
use StdOut\SimpleDataObjects\TypedDataCollection;

class BuiltInstanceValidationTest extends TestCase
{
    /** @return iterable<string, array{\Closure(list<BuiltLineData>): iterable<mixed>}> */
    public static function containers(): iterable
    {
        yield 'array' => [static fn (array $lines): array => $lines];
        yield 'Collection' => [static fn (array $lines): Collection => new Collection($lines)];
        yield 'TypedDataCollection' => [static fn (array $lines): TypedDataCollection => BuiltLineData::collection($lines)];
        yield 'generator' => [static fn (array $lines): \Generator => yield from $lines];
    }

    /** @param  \Closure(list<BuiltLineData>): iterable<mixed>  $container */
    #[DataProvider('containers')]
    public function test_instances_reach_hydration_untouched(\Closure $container): void
    {
        [$main, $first, $second] = [new BuiltLineData('x'), new BuiltLineData('aa'), new BuiltLineData('b')];
        $input = static fn (): array => ['main' => $main, 'lines' => $container([$first, $second])];

        BuiltOrderData::validate($input());
        BuiltFlattenData::validate(['id' => 1] + $input());

        $orders = [
            BuiltOrderData::fromValidated($input()),
            BuiltOrderData::fromValidatedResult($input())->value(),
            BuiltFlattenData::fromValidated(['id' => 1] + $input())->order,
            BuiltFlattenData::fromValidatedResult(['id' => 1] + $input())->value()->order,
            BuiltBatchData::fromValidated(['orders' => [$input()]])->orders[0],
            BuiltBatchData::fromValidatedResult(['orders' => [$input()]])->value()->orders[0],
        ];

        foreach ($orders as $order) {
            $this->assertSame([$main, $first, $second], [$order->main, ...$order->lines->all()]);
        }

        $this->assertSame(['x', 'aa', 'b'], [$main->sku, $first->sku, $second->sku]);
    }

    public function test_arrays_next_to_instances_are_validated_under_their_own_index(): void
    {
        $line = new BuiltLineData('x');
        $order = new BuiltOrderData($line, new TypedDataCollection([$line]));

        $this->assertErrors(['lines.0.sku', 'lines.2.sku'], BuiltOrderData::class, ['main' => $line, 'lines' => [['sku' => 'a'], $line, [], ['sku' => 'ok']]]);
        $this->assertErrors(['main.sku', 'lines.1.sku'], BuiltFlattenData::class, ['id' => 1, 'main' => ['sku' => 'a'], 'lines' => [$line, (object) ['sku' => 'b']]]);
        $this->assertErrors(['orders.1.main.sku', 'orders.1.lines.1.sku', 'orders.2.main', 'orders.2.main.sku'], BuiltBatchData::class, ['orders' => [
            $order,
            ['main' => ['sku' => 'a'], 'lines' => [$line, ['sku' => 'b']]],
            ['lines' => [$line]],
        ]]);

        $this->assertSame('x', $line->sku);
    }

    public function test_rules_that_need_the_wildcard_skip_instances(): void
    {
        $item = new DistinctItemData('a');
        $batch = new DistinctCollectionData(new TypedDataCollection([$item]));

        $this->assertErrors(['items.1.sku', 'items.2.sku', 'items.3.sku'], DistinctCollectionData::class, ['items' => [$item, ['sku' => 'a'], ['sku' => 'a'], 'oops']]);
        $this->assertErrors(['batches.1.items.1.sku', 'batches.1.items.2.sku'], DistinctBatchData::class, ['batches' => [
            $batch,
            ['items' => [$item, ['sku' => 'a'], ['sku' => 'a']]],
        ]]);

        $this->assertSame($batch, DistinctBatchData::fromValidated(['batches' => [$batch]])->batches[0]);
        $this->assertSame('a', $item->sku);
    }

    public function test_input_names_with_a_dot_are_followed(): void
    {
        $line = new BuiltLineData('x');
        $item = new DistinctItemData('a');

        $data = DottedCollectionData::fromValidated(['order.lines' => [$line], 'order.items' => [$item, ['sku' => 'b']]]);

        $this->assertSame([$line, $item], [$data->lines[0], $data->items[0]]);
        $this->assertErrors(['order.lines.1.sku', 'order.items.1.sku', 'order.items.2.sku'], DottedCollectionData::class, [
            'order.lines' => [$line, ['sku' => 'b']],
            'order.items' => [$item, ['sku' => 'b'], ['sku' => 'b']],
        ]);
    }

    public function test_rules_of_the_collection_itself_see_the_instances(): void
    {
        $input = ['main' => new BuiltLineData('x'), 'lines' => [new BuiltLineData('aa'), ['sku' => 'bb']]];

        [$data, $rules, $hydratable] = MetadataRegistry::get(BuiltOrderData::class)->validationInput($input);

        $this->assertSame($input, $data);
        $this->assertSame($input, $hydratable);
        $this->assertSame(['main' => ['required'], 'lines' => ['required', 'array'], 'lines.1.sku' => ['required', 'string', 'min:2']], $rules);
    }

    public function test_objects_hydration_cannot_read_are_reported_and_not_written_to(): void
    {
        $unreadable = new class implements Arrayable
        {
            public string $sku = 'aa';

            public function toArray(): never
            {
                throw new \RuntimeException('unreadable');
            }
        };

        $this->assertErrors(['main', 'main.sku', 'lines.0.sku'], BuiltOrderData::class, ['main' => $unreadable, 'lines' => [$unreadable]]);
        $this->assertErrors(['items.0.sku'], DistinctCollectionData::class, ['items' => [$unreadable]]);
        $this->assertErrors(['main.sku', 'lines'], BuiltOrderData::class, ['main' => ['sku' => 'a'], 'lines' => new \stdClass]);

        $this->assertSame('aa', $unreadable->sku);
    }

    public function test_an_unresolved_discriminator_does_not_expose_its_objects(): void
    {
        $line = new BuiltLineData('aa');

        $this->assertFalse(BuiltShipmentHolderData::fromValidatedResult(['shipment' => ['type' => 'unknown', 'lines' => [$line]]])->ok());
        $this->assertSame('aa', $line->sku);
        $this->assertSame($line, BuiltShipmentHolderData::fromValidated(['shipment' => ['type' => 'parcel', 'lines' => [$line]]])->shipment->lines[0]);
    }

    public function test_a_built_value_ignores_writes(): void
    {
        $value = new BuiltValue;
        $value['sku'] = 'aa';
        unset($value['sku']);

        $this->assertTrue(isset($value['sku']));
        $this->assertNull($value['sku']);
    }

    public function test_a_rule_that_cannot_be_compiled_does_not_escape_from_validated_result(): void
    {
        $this->assertSame(['$input' => 'Input could not be validated.'], UncompilableRuleData::fromValidatedResult(['name' => 'a'])->errors());
    }

    /**
     * @param  list<string>  $expected
     * @param  class-string<BaseData>  $class
     * @param  array<string, mixed>  $input
     */
    private function assertErrors(array $expected, string $class, array $input): void
    {
        foreach (['validate', 'fromValidated'] as $method) {
            try {
                $class::$method($input);
                $this->fail('Expected a ValidationException.');
            } catch (ValidationException $e) {
                $this->assertEqualsCanonicalizing($expected, array_keys($e->errors()));
            }
        }

        $this->assertSame([], array_diff($expected, array_keys($class::fromValidatedResult($input)->errors())));
    }
}
