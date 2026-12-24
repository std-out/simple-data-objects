<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\HydratorCompiler;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetGrandchildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetParentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetPipedChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetPlainChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetPlainParentData;

class PrivateSetPropertyTest extends TestCase
{
    private const array INPUT = [
        'name' => 'n',
        'bio' => 'bio',
        'owner' => ['name' => 'Bob', 'email' => 'bob@example.com'],
        'note' => 'note',
        'pin' => '1234',
        'slug' => 'slug',
    ];

    private string $dir;

    protected function setUp(): void
    {
        MetadataRegistry::flush();
        $this->dir = sys_get_temp_dir().'/sdo_private_set_'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        MetadataRegistry::setStoragePath($this->dir);
        MetadataRegistry::clearCache();
        MetadataRegistry::setStoragePath('');
        array_map(unlink(...), glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
    }

    /** @return iterable<string, array{class-string<PrivateSetParentData|PrivateSetPlainParentData>}> */
    public static function classes(): iterable
    {
        yield 'hybrid declaring class' => [PrivateSetParentData::class];
        yield 'hybrid child' => [PrivateSetChildData::class];
        yield 'hybrid grandchild' => [PrivateSetGrandchildData::class];
        yield 'constructor-less declaring class' => [PrivateSetPlainParentData::class];
        yield 'constructor-less child' => [PrivateSetPlainChildData::class];
        yield 'constructor-less child with pipes' => [PrivateSetPipedChildData::class];
    }

    /** @param  class-string<PrivateSetParentData|PrivateSetPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_every_factory_writes_them(string $class): void
    {
        $this->assertWritten($class::from(self::INPUT));
        $this->assertWritten($class::fromResult(self::INPUT)->value());
        $this->assertWritten($class::fromLazy(self::INPUT));
        $this->assertWritten($class::fromValidated(self::INPUT));
        $this->assertWritten($class::fromValidatedResult(self::INPUT)->value());
        $this->assertWritten($class::collection([self::INPUT])->first());
        $this->assertWritten($class::lazyCollection([self::INPUT])->first());
        $this->assertSame([null, null, null, null], self::restricted($class::from(['name' => 'n', 'slug' => 's'])));
        $this->assertSame(['bio'], array_keys($class::fromValidatedResult(['bio' => 'b'] + self::INPUT)->errors()));
    }

    /** @param  class-string<PrivateSetParentData|PrivateSetPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_rows_of_an_xml_file_are_written(string $class): void
    {
        mkdir($this->dir);
        file_put_contents($this->dir.'/rows.xml', '<rows><row><name>n</name><slug>slug</slug><bio>bio</bio></row></rows>');

        $row = $class::lazyXml($this->dir.'/rows.xml', 'rows/row')->first();

        $this->assertSame(['n', 'bio'], [$row?->name, $row->bio]);
    }

    /** @param  class-string<PrivateSetParentData|PrivateSetPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_with_carries_them_over_and_overrides_them(string $class): void
    {
        $original = $class::from(self::INPUT);

        $this->assertWritten($original->with());
        $this->assertSame(['changed', $original->owner, 'note', '1234'], self::restricted($original->with(bio: 'changed')));
        $this->assertSame(['bio', $original->owner, 'changed', '4321'], self::restricted($original->with(note: 'changed', pin: '4321')));
        $this->assertSame('changed', $original->with(slug: 'changed')->slug);
        $this->assertWritten($original);
    }

    /** @param  class-string<PrivateSetParentData|PrivateSetPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_a_hydrator_restored_from_the_file_cache_writes_them(string $class): void
    {
        MetadataRegistry::setStoragePath($this->dir);
        $class::from(self::INPUT);
        $this->assertTrue(MetadataRegistry::isPersisted($class));
        MetadataRegistry::flush();

        MetadataRegistry::get($class);

        $this->assertArrayHasKey($class, HydratorCompiler::$hydrators);
        $this->assertWritten($class::from(self::INPUT));
        $this->assertWritten($class::from(self::INPUT)->with());
    }

    /** @param  class-string<PrivateSetParentData|PrivateSetPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_field_errors_are_collected(string $class): void
    {
        $errors = $class::fromResult(['owner' => ['name' => 'Bob'], 'bio' => ['x']] + self::INPUT)->errors();

        $this->assertSame(['bio', 'owner.email'], array_keys($errors));
    }

    public function test_a_sensitive_value_rejected_by_its_setter_does_not_reach_the_error(): void
    {
        foreach ([PrivateSetChildData::class, PrivateSetPlainChildData::class] as $class) {
            $this->assertSame(
                ['pin' => DataHydrationException::invalidSensitiveValue($class, 'pin')->getMessage()],
                $class::fromResult(['pin' => 'bad-pin'] + self::INPUT)->errors(),
            );
        }
    }

    public function test_only_setters_private_to_a_parent_are_written_through_it(): void
    {
        $source = static fn (string $class): string => HydratorCompiler::generate($class, MetadataRegistry::get($class));

        $this->assertStringNotContainsString('PrivateProperty::write', $source(PrivateSetParentData::class));
        $this->assertStringNotContainsString('PrivateProperty::write', $source(PrivateSetPlainParentData::class));

        foreach ([PrivateSetGrandchildData::class => PrivateSetParentData::class, PrivateSetPlainChildData::class => PrivateSetPlainParentData::class] as $class => $owner) {
            $this->assertSame(3, substr_count($source($class), "PrivateProperty::write(\$o, \\{$owner}::class, ["));
            $this->assertStringContainsString('$o->note = ', $source($class));
            $this->assertStringContainsString('$o->slug = ', $source($class));
        }
    }

    private function assertWritten(PrivateSetParentData|PrivateSetPlainParentData|null $data): void
    {
        $this->assertNotNull($data);
        $this->assertSame(['n', 'slug'], [$data->name, $data->slug]);
        $this->assertSame(['bio', 'note', '1234'], [$data->bio, $data->note, $data->pin]);
        $this->assertSame('Bob', $data->owner?->name);
    }

    /** @return list<mixed> */
    private static function restricted(PrivateSetParentData|PrivateSetPlainParentData $data): array
    {
        return [$data->bio, $data->owner, $data->note, $data->pin];
    }
}
