<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Support\HydratorCompiler;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateConstructorChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PrivateConstructorData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ProtectedConstructorData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ThrowsTypeErrorData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;

class RestrictedConstructorTest extends TestCase
{
    private const string PAN = '4111111111111111';

    protected function setUp(): void
    {
        MetadataRegistry::flush();
    }

    /** @return iterable<string, array{class-string<ProtectedConstructorData|PrivateConstructorData>}> */
    public static function classes(): iterable
    {
        yield 'protected' => [ProtectedConstructorData::class];
        yield 'private' => [PrivateConstructorData::class];
        yield 'inherited private' => [PrivateConstructorChildData::class];
    }

    /** @param  class-string<ProtectedConstructorData|PrivateConstructorData>  $class */
    #[DataProvider('classes')]
    public function test_every_factory_and_with_call_a_non_public_constructor(string $class): void
    {
        $input = ['name' => 'Ada'];
        $data = $class::from($input);

        $this->assertInstanceOf($class, $data);
        $this->assertSame('Ada', $data->name);
        $this->assertSame('Ada', $class::fromLazy($input)->name);
        $this->assertSame('Ada', $class::fromResult($input)->value()->name);
        $this->assertSame('Ada', $class::fromValidated($input)->name);
        $this->assertSame('Bob', $data->with(name: 'Bob')->name);
        $this->assertSame(['$construct' => 'Name rejected.'], $class::fromResult(['name' => ''])->errors());
        $this->assertNull($class::tryFrom(['name' => '']));
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function rejectedInput(): iterable
    {
        yield 'from' => [static fn () => PrivateConstructorData::from(['name' => self::PAN])];
        yield 'fromLazy' => [static fn () => PrivateConstructorData::fromLazy(['name' => self::PAN])->name];
        yield 'with' => [static fn () => PrivateConstructorData::from(['name' => 'Ada'])->with(name: self::PAN)];
        yield 'protected with' => [static fn () => ProtectedConstructorData::from(['name' => 'Ada'])->with(name: '', pan: self::PAN)];
    }

    #[DataProvider('rejectedInput')]
    public function test_the_constructor_error_is_thrown_without_its_arguments(\Closure $call): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            $call();
            $this->fail('Expected the constructor to throw.');
        } catch (\DomainException $e) {
            $this->assertSame('Name rejected.', $e->getMessage());
            $frames = array_filter($e->getTrace(), static fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'StdOut\SimpleDataObjects\\') && ! str_ends_with($frame['class'] ?? '', 'Test'));
            $this->assertNotEmpty($frames);
            $this->assertStringNotContainsString(self::PAN, print_r(array_column($frames, 'args'), true));
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }
    }

    public function test_a_public_constructor_is_called_directly(): void
    {
        $source = HydratorCompiler::generate(UserData::class, MetadataRegistry::get(UserData::class));

        $this->assertStringContainsString('return new \\'.UserData::class.'(', $source);
        $this->assertStringNotContainsString('RestrictedConstructor', $source);
    }

    public function test_an_anonymous_class_is_rejected_by_name_of_its_file(): void
    {
        $data = new class('Ada') extends BaseData
        {
            public function __construct(public readonly string $name) {}
        };
        $line = __LINE__ - 4;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('An anonymous class cannot be a data class — declare the one in '.__FILE__.":{$line} with a name.");

        $data->toArray();
    }

    public function test_a_public_constructor_that_throws_is_not_called_again(): void
    {
        ThrowsTypeErrorData::$calls = 0;
        $data = ThrowsTypeErrorData::fromLazy(['count' => 5]);

        try {
            $data->toArray();
            $this->fail('Expected a TypeError.');
        } catch (\TypeError $e) {
            $this->assertSame('Count rejected.', $e->getMessage());
        }

        $this->assertSame(1, ThrowsTypeErrorData::$calls);
    }
}
