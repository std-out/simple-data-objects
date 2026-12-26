<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Support\SerializerCompiler;
use StdOut\SimpleDataObjects\Tests\Fixtures\ParentPrivateChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ParentPrivateData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ParentPrivateGrandchildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ParentPrivateSecretChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivatePropertiesChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivatePropertiesRedeclaredData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UnstoredParameterData;

class ParentPrivatePropertyTest extends TestCase
{
    private const array INPUT = [
        'api_token' => 'T',
        'day' => '2026-12-23',
        'owner' => ['name' => 'Bob', 'email' => 'bob@example.com'],
        'name' => 'Alice',
        'internalNote' => 'internal',
        'secret' => 'hidden',
        'audit' => 'trail',
        'label' => 'L',
        'pin' => '1234',
    ];

    private const array OUTPUT = [
        'api_token' => 'T',
        'day' => '2026-12-23',
        'owner' => ['name' => 'Bob', 'email' => 'bob@example.com', 'phone' => null],
        'name' => 'Alice',
        'label' => 'L',
    ];

    private string $dir;

    protected function setUp(): void
    {
        MetadataRegistry::flush();
        $this->dir = sys_get_temp_dir().'/sdo_private_'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        MetadataRegistry::setStoragePath($this->dir);
        MetadataRegistry::clearCache();
        MetadataRegistry::setStoragePath('');
        @rmdir($this->dir);
    }

    /** @return iterable<string, array{class-string<ParentPrivateData>}> */
    public static function classes(): iterable
    {
        yield 'declaring class' => [ParentPrivateData::class];
        yield 'direct child' => [ParentPrivateChildData::class];
        yield 'grandchild' => [ParentPrivateGrandchildData::class];
    }

    /** @param  class-string<ParentPrivateData>  $class */
    #[DataProvider('classes')]
    public function test_private_properties_are_serialized(string $class): void
    {
        $this->assertSerializes($class);
    }

    /** @param  class-string<ParentPrivateData>  $class */
    #[DataProvider('classes')]
    public function test_a_serializer_restored_from_the_file_cache_reads_them_too(string $class): void
    {
        MetadataRegistry::setStoragePath($this->dir);
        $class::from(self::INPUT)->toArray();
        $this->assertTrue(MetadataRegistry::isPersisted($class));
        MetadataRegistry::flush();

        MetadataRegistry::get($class);

        $this->assertArrayHasKey($class, SerializerCompiler::$serializers);
        $this->assertSerializes($class);
    }

    /** @param  class-string<ParentPrivateData>  $class */
    #[DataProvider('classes')]
    public function test_equals_and_diff_compare_them(string $class): void
    {
        $a = $class::from(self::INPUT);

        $this->assertTrue($a->equals($class::from(self::INPUT)));
        $this->assertFalse($a->equals($class::from(['api_token' => 'other'] + self::INPUT)));
        $this->assertSame(['api_token' => ['T', 'other']], $a->diff($class::from(['api_token' => 'other'] + self::INPUT)));
    }

    public function test_encrypted_ones_are_compared_by_plaintext(): void
    {
        $a = new ParentPrivateSecretChildData('abc');

        $this->assertTrue($a->equals(new ParentPrivateSecretChildData('abc')));
        $this->assertSame([], $a->diff(new ParentPrivateSecretChildData('abc')));
        $this->assertFalse($a->equals(new ParentPrivateSecretChildData('xyz')));
        $this->assertSame('abc', ParentPrivateSecretChildData::from($a->toArray())->secret());
    }

    public function test_a_redeclared_property_wins_over_the_parents(): void
    {
        $this->assertSame(['token' => 'child', 'name' => 'Alice'], PrivatePropertiesRedeclaredData::from(['token' => 'child', 'name' => 'Alice'])->toArray());
    }

    public function test_null_values_are_kept(): void
    {
        $input = ['token' => null, 'secret' => 's', 'note' => null, 'name' => 'Alice'];

        $this->assertSame($input, PrivatePropertiesChildData::from($input)->toArray());
    }

    public function test_sensitive_ones_stay_redacted_and_block_serialize(): void
    {
        $data = ParentPrivateGrandchildData::from(self::INPUT);

        $this->assertStringNotContainsString('1234', print_r($data, true));

        $this->expectExceptionMessage("field 'pin' is #[Sensitive]");

        serialize($data);
    }

    public function test_only_parent_private_properties_are_read_through_their_owner(): void
    {
        $source = static fn (string $class): string => SerializerCompiler::generate($class, MetadataRegistry::get($class));

        foreach ([ParentPrivateData::class, PrivatePropertiesRedeclaredData::class, UnstoredParameterData::class] as $class) {
            $this->assertStringNotContainsString('PrivateProperty::read', $source($class));
        }

        $this->assertStringContainsString('PrivateProperty::read($o, \\'.ParentPrivateData::class."::class, 'token')", $source(ParentPrivateGrandchildData::class));
        $this->assertStringContainsString("\$r['label'] = \$o->label;", $source(ParentPrivateGrandchildData::class));
        $this->assertStringContainsString('$v = $o->title;', $source(UnstoredParameterData::class));
    }

    /** @param  class-string<ParentPrivateData>  $class */
    private function assertSerializes(string $class): void
    {
        $data = $class::from(self::INPUT);

        $this->assertSame(self::OUTPUT, $data->toArray());
        $this->assertSame(self::OUTPUT, $data->toLivewire());
        $this->assertSame(json_encode(self::OUTPUT), $data->toJson());
        $this->assertSame(self::OUTPUT, $data->toArray('undeclared'));
        $this->assertEquals(self::OUTPUT + ['audit' => 'trail', 'internalNote' => 'internal'], $data->toArray('admin'));
        $this->assertEquals(
            self::OUTPUT + ['note' => 'n', 'nick' => 'k', 'bio' => 'b'],
            $class::from(self::INPUT + ['note' => 'n', 'nick' => 'k', 'bio' => 'b'])->toArray(),
        );
    }
}
