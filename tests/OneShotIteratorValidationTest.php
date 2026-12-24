<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\InputTypeCastData;
use StdOut\SimpleDataObjects\Tests\Fixtures\IteratorOrderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\IteratorOrderLineData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PipedIteratorOrderData;

class OneShotIteratorValidationTest extends TestCase
{
    /** @param  array<mixed>  $items */
    private static function generator(array $items): \Generator
    {
        yield from $items;
    }

    /** @return iterable<string, array{class-string<IteratorOrderData>, \Closure(array<mixed>): \Traversable<mixed, mixed>}> */
    public static function iterators(): iterable
    {
        foreach (['plain' => IteratorOrderData::class, 'piped' => PipedIteratorOrderData::class] as $name => $class) {
            yield "{$name}, generator" => [$class, self::generator(...)];
            yield "{$name}, ArrayIterator" => [$class, static fn (array $items): \ArrayIterator => new \ArrayIterator($items)];
            yield "{$name}, NoRewindIterator" => [$class, static fn (array $items): \NoRewindIterator => new \NoRewindIterator(self::generator($items))];
        }
    }

    /** @return list<string> */
    private static function skus(IteratorOrderData $order): array
    {
        return $order->items->map(static fn (IteratorOrderLineData $line): string => $line->sku)->all();
    }

    /**
     * @param  class-string<IteratorOrderData>  $class
     * @param  \Closure(array<mixed>): \Traversable<mixed, mixed>  $iterator
     */
    #[DataProvider('iterators')]
    public function test_valid_items_are_validated_and_hydrated(string $class, \Closure $iterator): void
    {
        $input = static fn (): array => ['items' => $iterator([
            ['sku' => 'aa'],
            $iterator(['sku' => 'bb']),
            (object) ['sku' => 'cc', 'options' => $iterator([['name' => 'Alice']])],
            '{"sku":"dd"}',
        ])];

        $class::validate($input());

        foreach ([$class::fromValidated($input()), $class::fromValidatedResult($input())->value()] as $order) {
            $this->assertSame(['aa', 'bb', 'cc', 'dd'], self::skus($order));
            $this->assertSame('Alice', $order->items[2]->options[0]->name);
        }
    }

    /**
     * @param  class-string<IteratorOrderData>  $class
     * @param  \Closure(array<mixed>): \Traversable<mixed, mixed>  $iterator
     */
    #[DataProvider('iterators')]
    public function test_invalid_items_are_reported_by_path(string $class, \Closure $iterator): void
    {
        $input = static fn (): array => ['items' => $iterator([
            'first' => ['sku' => 'a'],
            'second' => $iterator(['sku' => 'bb', 'options' => $iterator([['name' => 'Al']])]),
        ])];
        $expected = ['items.first.sku', 'items.second.options.0.name'];

        foreach (['validate', 'fromValidated'] as $method) {
            try {
                $class::$method($input());
                $this->fail('Expected a ValidationException.');
            } catch (ValidationException $e) {
                $this->assertEqualsCanonicalizing($expected, array_keys($e->errors()));
            }
        }

        $this->assertEqualsCanonicalizing($expected, array_keys($class::fromValidatedResult($input())->errors()));
    }

    /**
     * @param  class-string<IteratorOrderData>  $class
     * @param  \Closure(array<mixed>): \Traversable<mixed, mixed>  $iterator
     */
    #[DataProvider('iterators')]
    public function test_a_nested_object_is_read_from_an_iterator(string $class, \Closure $iterator): void
    {
        $input = static fn (): array => ['items' => [], 'main' => $iterator(['sku' => 'aa', 'options' => $iterator([['name' => 'Alice']])])];

        foreach ([$class::fromValidated($input()), $class::fromValidatedResult($input())->value()] as $order) {
            $this->assertSame('aa', $order->main?->sku);
            $this->assertSame('Alice', $order->main->options[0]->name);
        }
    }

    /**
     * @param  class-string<IteratorOrderData>  $class
     * @param  \Closure(array<mixed>): \Traversable<mixed, mixed>  $iterator
     */
    #[DataProvider('iterators')]
    public function test_aliases_keep_their_precedence_and_unknown_keys_are_rejected(string $class, \Closure $iterator): void
    {
        $lines = static fn (string $sku): \Traversable => $iterator([['sku' => $sku]]);

        foreach (['fromValidated', 'fromValidatedResult'] as $method) {
            $order = static fn (array $input): IteratorOrderData => ($data = $class::$method($input)) instanceof IteratorOrderData ? $data : $data->value();

            $this->assertSame(['alias'], self::skus($order(['lines' => $lines('alias')])));
            $this->assertSame(['primary'], self::skus($order(['lines' => $lines('alias'), 'items' => $lines('primary')])));
        }

        $this->assertSame(['$unknown'], array_keys($class::fromValidatedResult(['lines' => $lines('alias'), 'extra' => 1])->errors()));

        $this->expectException(DataHydrationException::class);

        $class::fromValidated(['lines' => $lines('alias'), 'extra' => 1]);
    }

    public function test_the_materialized_input_keeps_the_key_it_was_given_under(): void
    {
        $meta = MetadataRegistry::get(IteratorOrderData::class);

        $this->assertSame(['lines' => [['sku' => 'aa']]], $meta->validationInput(['lines' => self::generator([['sku' => 'aa']])])[2]);

        $input = ['lines' => [(object) ['sku' => 'aa']], 'main' => '{"sku":"bb"}'];

        $this->assertSame($input, $meta->validationInput($input)[2]);
    }

    public function test_an_iterator_is_read_once(): void
    {
        $reads = 0;
        $items = LazyCollection::make(static function () use (&$reads): \Generator {
            $reads++;

            yield ['sku' => 'aa'];
        });

        IteratorOrderData::fromValidated(['items' => $items]);
        IteratorOrderData::fromValidatedResult(['items' => $items]);

        $this->assertSame(2, $reads);
    }

    public function test_items_under_repeated_or_non_scalar_keys_are_all_kept(): void
    {
        $repeated = static function (): \Generator {
            yield 'k' => ['sku' => 'aa'];
            yield 'k' => ['sku' => 'bb'];
            yield new \stdClass => ['sku' => 'cc'];
        };

        $this->assertSame(['aa', 'bb', 'cc'], self::skus(IteratorOrderData::fromValidated(['items' => $repeated()])));
        $this->assertSame(['aa', 'bb', 'cc'], self::skus(IteratorOrderData::fromValidatedResult(['items' => $repeated()])->value()));
    }

    public function test_a_failing_iterator_does_not_escape_from_validated_result(): void
    {
        $failing = static function (): \Generator {
            yield ['sku' => 'aa'];

            throw new \RuntimeException('connection lost');
        };

        foreach ([IteratorOrderData::class, PipedIteratorOrderData::class] as $class) {
            $this->assertSame(['$input' => 'Input could not be normalized.'], $class::fromValidatedResult(['items' => $failing()])->errors());
        }

        $this->expectExceptionMessage('connection lost');

        IteratorOrderData::fromValidated(['items' => $failing()]);
    }

    public function test_a_cast_receives_its_iterator_unless_validation_used_it_up(): void
    {
        $this->assertSame('ArrayIterator', InputTypeCastData::fromValidated(['name' => new \ArrayIterator(['name' => 'Alice'])])->name->name);
        $this->assertSame('array', InputTypeCastData::fromValidated(['name' => self::generator(['name' => 'Alice'])])->name->name);
    }
}
