<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Support\SerializerCompiler;
use StdOut\SimpleDataObjects\Tests\Fixtures\ContextHiddenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ContextNestedData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NullableFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\OptionalIgnoredData;
use StdOut\SimpleDataObjects\Tests\Fixtures\RetypedPropertyData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UnstoredParameterData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;

class SerializerCompilerTest extends TestCase
{
    protected function setUp(): void
    {
        MetadataRegistry::flush();
    }

    private static function nested(): ContextNestedData
    {
        return new ContextNestedData('label', new ContextHiddenData('Alice', 'note', 'secret'));
    }

    public function test_only_properties_of_a_scalar_type_are_read_without_a_check(): void
    {
        $source = static fn (string $class): string => SerializerCompiler::generate($class, MetadataRegistry::get($class));

        $this->assertStringNotContainsString('is_scalar', $source(UserData::class));
        $this->assertStringContainsString("\$r['label'] = \$o->label;", $source(RetypedPropertyData::class));
        $this->assertStringContainsString('is_scalar', $source(UnstoredParameterData::class));

        $data = new RetypedPropertyData('active', 'a');
        $data->label = 'b';

        $this->assertSame(['status' => 'active', 'label' => 'b'], $data->toArray());
    }

    public function test_undeclared_contexts_share_one_compiled_serializer_and_the_cache_is_bounded(): void
    {
        $data = self::nested();

        for ($i = 0; $i < 500; $i++) {
            $this->assertSame(['label' => 'label', 'detail' => ['name' => 'Alice']], $data->toArray("context-{$i}"));
        }

        $this->assertCount(64, SerializerCompiler::$contextualSerializers[ContextNestedData::class]);
        $this->assertCount(1, array_unique(array_map(spl_object_id(...), SerializerCompiler::$contextualSerializers[ContextNestedData::class])));
    }

    public function test_undeclared_context_is_still_passed_to_nested_objects(): void
    {
        $data = self::nested();

        for ($i = 0; $i < 100; $i++) {
            $data->toArray("context-{$i}");
        }

        $this->assertSame(['label' => 'label', 'detail' => ['name' => 'Alice', 'internalNote' => 'note']], $data->toArray('admin'));
        $this->assertArrayNotHasKey('admin', SerializerCompiler::$contextualSerializers[ContextNestedData::class]);
    }

    public function test_declared_contexts_are_cached_even_beyond_the_bound(): void
    {
        $data = new ContextHiddenData('Alice', 'note', 'secret');

        for ($i = 0; $i < 100; $i++) {
            $data->toArray("context-{$i}");
        }

        $this->assertSame(['name' => 'Alice', 'internalNote' => 'note'], $data->toArray('admin'));
        $this->assertArrayHasKey('admin', SerializerCompiler::$contextualSerializers[ContextHiddenData::class]);
        $this->assertNotSame(
            SerializerCompiler::$contextualSerializers[ContextHiddenData::class]['admin'],
            SerializerCompiler::$contextualSerializers[ContextHiddenData::class]['context-0'],
        );
    }

    public function test_compiling_the_default_serializer_twice_returns_the_cached_closure(): void
    {
        $first = SerializerCompiler::compile(UserData::class);

        $this->assertSame($first, SerializerCompiler::compile(UserData::class));
        $this->assertSame($first, SerializerCompiler::$serializers[UserData::class]);
    }

    public function test_a_null_flattened_value_writes_no_key_in_any_context(): void
    {
        $data = new NullableFlattenData('Alice');

        $this->assertSame(['name' => 'Alice'], $data->toArray());
        $this->assertSame(['name' => 'Alice'], $data->toArray('admin'));
    }

    public function test_ignore_if_null_on_an_optional_field_drops_both_null_and_missing(): void
    {
        $this->assertSame(['id' => 1], OptionalIgnoredData::from(['id' => 1])->toArray());
        $this->assertSame(['id' => 1], OptionalIgnoredData::from(['id' => 1, 'bio' => null])->toArray());
        $this->assertSame(['id' => 1, 'bio' => 'x'], OptionalIgnoredData::from(['id' => 1, 'bio' => 'x'])->toArray());
    }
}
