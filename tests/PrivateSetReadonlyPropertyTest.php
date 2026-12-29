<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetReadonlyChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetReadonlyParentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetReadonlyPlainChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateSetReadonlyPlainParentData;

class PrivateSetReadonlyPropertyTest extends TestCase
{
    private const array INPUT = [
        'code' => 'A1',
        'rank' => 3,
        'bio' => 'bio',
        'owner' => ['name' => 'Bob', 'email' => 'bob@example.com', 'phone' => null],
        'note' => 'note',
    ];

    /** @return iterable<string, array{class-string<PrivateSetReadonlyParentData|PrivateSetReadonlyPlainParentData>}> */
    public static function classes(): iterable
    {
        yield 'hybrid declaring class' => [PrivateSetReadonlyParentData::class];
        yield 'hybrid child' => [PrivateSetReadonlyChildData::class];
        yield 'constructor-less declaring class' => [PrivateSetReadonlyPlainParentData::class];
        yield 'constructor-less child' => [PrivateSetReadonlyPlainChildData::class];
    }

    /** @param  class-string<PrivateSetReadonlyParentData|PrivateSetReadonlyPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_every_factory_writes_them(string $class): void
    {
        $this->assertEquals(self::INPUT, $class::from(self::INPUT)->toArray());
        $this->assertEquals(self::INPUT, $class::fromLazy(self::INPUT)->toArray());
        $this->assertEquals(self::INPUT, $class::fromResult(self::INPUT)->value()->toArray());
        $this->assertSame('bio', $class::fromLazy(self::INPUT)->bio);
        $this->assertNull($class::from(['code' => 'A1', 'rank' => 3, 'note' => 'note'])->bio);
    }

    /** @param  class-string<PrivateSetReadonlyParentData|PrivateSetReadonlyPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_with_carries_them_over_and_overrides_them(string $class): void
    {
        foreach ([$class::from(self::INPUT), $class::fromLazy(self::INPUT)] as $original) {
            $this->assertEquals(self::INPUT, $original->with()->toArray());
            $this->assertEquals(['bio' => 'changed'] + self::INPUT, $original->with(bio: 'changed')->toArray());
            $this->assertEquals(['code' => 'B2', 'note' => 'other', 'rank' => 4] + self::INPUT, $original->with(code: 'B2', note: 'other', rank: 4)->toArray());
            $this->assertSame($original->owner, $original->with(code: 'B2')->owner);
            $this->assertEquals(self::INPUT, $original->toArray());
        }
    }

    /** @param  class-string<PrivateSetReadonlyParentData|PrivateSetReadonlyPlainParentData>  $class */
    #[DataProvider('classes')]
    public function test_equals_compares_them(string $class): void
    {
        $data = $class::from(self::INPUT);

        $this->assertTrue($data->equals($class::from(self::INPUT)));
        $this->assertTrue($data->equals($class::fromLazy(self::INPUT)));

        foreach (['code' => 'B2', 'rank' => 4, 'bio' => null, 'owner' => null, 'note' => 'other'] as $field => $value) {
            $this->assertFalse($data->equals($data->with(...[$field => $value])), $field);
        }
    }
}
