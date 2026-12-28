<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\CacheWarmer;
use StdOut\SimpleDataObjects\Support\HydratorCompiler;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Support\TypeScriptGenerator;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VariadicConstructorData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VariadicHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VariadicInputOnlyData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VariadicItemsData;

class VariadicConstructorTest extends TestCase
{
    private const array CLASSES = [
        VariadicConstructorData::class,
        VariadicHolderData::class,
        VariadicInputOnlyData::class,
        VariadicItemsData::class,
    ];

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/sdo_variadic_'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        MetadataRegistry::flush();
    }

    protected function tearDown(): void
    {
        MetadataRegistry::setStoragePath($this->dir);
        MetadataRegistry::clearCache();
        MetadataRegistry::setStoragePath('');
        array_map(unlink(...), glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    private function warmCache(): void
    {
        $files = array_map(static fn (string $class): string => __DIR__.'/Fixtures/'.substr($class, strrpos($class, '\\') + 1).'.php', self::CLASSES);

        $this->assertEqualsCanonicalizing(self::CLASSES, CacheWarmer::warm($this->dir, $files)['warmed']);

        MetadataRegistry::flush();

        foreach (self::CLASSES as $class) {
            MetadataRegistry::get($class);
            $this->assertArrayHasKey($class, HydratorCompiler::$hydrators);
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function cacheStates(): iterable
    {
        yield 'fresh metadata' => [false];
        yield 'warmed file cache' => [true];
    }

    #[DataProvider('cacheStates')]
    public function test_an_object_created_with_new_is_serialized_and_compared(bool $warmed): void
    {
        if ($warmed) {
            $this->warmCache();
        }

        $data = new VariadicConstructorData('a', 'b');

        $this->assertSame(['tags' => ['a', 'b']], $data->toArray());
        $this->assertSame('{"tags":["a","b"]}', $data->toJson());
        $this->assertTrue($data->equals(new VariadicConstructorData('a', 'b')));
        $this->assertSame(['tags' => [['a', 'b'], ['c']]], $data->diff(new VariadicConstructorData('c')));
        $this->assertSame(['nested' => ['tags' => ['a', 'b']]], new VariadicHolderData($data)->toArray());

        $items = new VariadicItemsData('Team', new UserData('Ada', 'ada@example.com'));

        $this->assertSame(['name' => 'Team', 'users' => [['name' => 'Ada', 'email' => 'ada@example.com', 'phone' => null]]], $items->toArray());
    }

    #[DataProvider('cacheStates')]
    public function test_the_schema_describes_the_property_that_holds_the_values(bool $warmed): void
    {
        if ($warmed) {
            $this->warmCache();
        }

        $this->assertSame(
            ['type' => 'object', 'properties' => ['tags' => ['type' => 'array']], 'required' => ['tags']],
            VariadicConstructorData::jsonSchema(),
        );
        $this->assertSame(['type' => 'array', 'items' => ['$ref' => '#/$defs/UserData']], VariadicItemsData::jsonSchema()['properties']['users']);
        $this->assertSame("export interface VariadicConstructorData {\n  tags: unknown[];\n}\n\n", TypeScriptGenerator::generate([VariadicConstructorData::class]));
        $this->assertSame("export interface VariadicItemsData {\n  name: string;\n  users: UserData[];\n}\n\n", TypeScriptGenerator::generate([VariadicItemsData::class]));
    }

    #[DataProvider('cacheStates')]
    public function test_a_variadic_parameter_without_a_property_is_not_written(bool $warmed): void
    {
        if ($warmed) {
            $this->warmCache();
        }

        $data = new VariadicInputOnlyData('Ada', 'a', 'b');

        $this->assertSame('a,b', $data->joined());
        $this->assertSame(['name' => 'Ada', 'note' => null], $data->toArray());
        $this->assertTrue($data->equals(new VariadicInputOnlyData('Ada')));
        $this->assertSame(['name', 'note'], array_keys(VariadicInputOnlyData::jsonSchema()['properties']));
        $this->assertSame("export interface VariadicInputOnlyData {\n  name: string;\n  note: string | null;\n}\n\n", TypeScriptGenerator::generate([VariadicInputOnlyData::class]));
    }

    /** @return iterable<string, array{class-string<BaseData>, \Closure(): mixed, bool}> */
    public static function hydrations(): iterable
    {
        foreach (self::cacheStates() as $state => [$warmed]) {
            foreach ([
                VariadicConstructorData::class => [['tags' => 'a'], static fn (): BaseData => new VariadicConstructorData('a')],
                VariadicItemsData::class => [['name' => 'Team', 'users' => []], static fn (): BaseData => new VariadicItemsData('Team')],
                VariadicInputOnlyData::class => [['name' => 'Ada', 'tags' => 'a'], static fn (): BaseData => new VariadicInputOnlyData('Ada')],
            ] as $class => [$input, $new]) {
                $calls = [
                    'from' => static fn () => $class::from($input),
                    'fromJson' => static fn () => $class::fromJson(json_encode($input, JSON_THROW_ON_ERROR)),
                    'tryFrom' => static fn () => $class::tryFrom($input),
                    'tryFrom without fields' => static fn () => $class::tryFrom([]),
                    'tryFrom with an unknown key' => static fn () => $class::tryFrom(['unknown' => 1]),
                    'fromLazy' => static fn () => $class::fromLazy($input)->toArray(),
                    'fromResult' => static fn () => $class::fromResult($input),
                    'fromValidated' => static fn () => $class::fromValidated($input),
                    'fromValidatedResult' => static fn () => $class::fromValidatedResult($input),
                    'collection' => static fn () => $class::collection([$input]),
                    'lazyCollection' => static fn () => $class::lazyCollection([$input])->all(),
                    'lazyXml' => static fn () => $class::lazyXml(__DIR__.'/Fixtures/variadic.xml', 'rows/row')->all(),
                    'with' => static fn () => $new()->with(),
                    'with an override' => static fn () => $new()->with(tags: ['b']),
                ];

                foreach ($calls as $name => $call) {
                    yield "{$class}, {$name}, {$state}" => [$class, $call, $warmed];
                }
            }
        }
    }

    /** @param  class-string<BaseData>  $class */
    #[DataProvider('hydrations')]
    public function test_every_way_to_hydrate_throws(string $class, \Closure $call, bool $warmed): void
    {
        if ($warmed) {
            $this->warmCache();
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("{$class}: variadic constructor parameters cannot be hydrated — declare an array parameter instead, or create the object with new.");

        $call();
    }

    #[DataProvider('cacheStates')]
    public function test_a_nested_variadic_class_is_reported_under_its_field(bool $warmed): void
    {
        if ($warmed) {
            $this->warmCache();
        }

        $message = VariadicConstructorData::class.': variadic constructor parameters cannot be hydrated';
        $input = ['nested' => ['tags' => ['a']]];

        $this->assertStringContainsString($message, VariadicHolderData::fromResult($input)->errors()['nested']);

        foreach ([VariadicHolderData::from(...), VariadicHolderData::tryFrom(...)] as $hydrate) {
            try {
                $hydrate($input);
                $this->fail('Expected the class error to be thrown.');
            } catch (DataHydrationException $e) {
                $this->assertInstanceOf(\InvalidArgumentException::class, $e->getPrevious());
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    #[DataProvider('cacheStates')]
    public function test_an_instance_that_is_already_built_is_accepted(bool $warmed): void
    {
        if ($warmed) {
            $this->warmCache();
        }

        $data = new VariadicConstructorData('a');

        $this->assertSame($data, VariadicConstructorData::from($data));
        $this->assertSame($data, VariadicConstructorData::collection([$data])->first());
        $this->assertSame($data, VariadicHolderData::from(['nested' => $data])->nested);
    }
}
