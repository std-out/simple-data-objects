<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\AbstractPlainData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ChargeData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ConflictCollectionCastData;
use StdOut\SimpleDataObjects\Tests\Fixtures\EventData;
use StdOut\SimpleDataObjects\Tests\Fixtures\InvalidCollectionData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ScalarData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VariadicConstructorData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VariadicHolderData;

class TryFromTest extends TestCase
{
    public function test_returns_instance_on_valid_data(): void
    {
        $user = UserData::tryFrom(['name' => 'Alice', 'email' => 'alice@example.com']);

        $this->assertInstanceOf(UserData::class, $user);
        $this->assertSame('Alice', $user->name);
    }

    public function test_returns_null_on_missing_required_field(): void
    {
        $user = UserData::tryFrom(['name' => 'Alice']);

        $this->assertNull($user);
    }

    public function test_returns_null_on_empty_input(): void
    {
        $this->assertNull(UserData::tryFrom([]));
    }

    public function test_returns_null_on_invalid_type(): void
    {
        $this->assertNull(UserData::tryFrom('not-an-array'));
    }

    public function test_returns_null_on_null_input(): void
    {
        $this->assertNull(UserData::tryFrom(null));
    }

    public function test_returns_null_when_cast_fails(): void
    {
        $event = EventData::tryFrom(['name' => 'Conf', 'startsAt' => 'not-a-date']);

        $this->assertNull($event);
    }

    public function test_returns_instance_with_optional_fields_absent(): void
    {
        $user = UserData::tryFrom(['name' => 'Alice', 'email' => 'a@b.com']);

        $this->assertInstanceOf(UserData::class, $user);
        $this->assertNull($user->phone);
    }

    public function test_try_from_does_not_throw(): void
    {
        $result = UserData::tryFrom(['completely' => 'wrong', 'data' => true]);

        $this->assertNull($result);
    }

    /** @return iterable<string, array{class-string<BaseData>, class-string<\Throwable>, string}> */
    public static function brokenClasses(): iterable
    {
        yield 'conflicting attributes' => [ConflictCollectionCastData::class, \InvalidArgumentException::class, 'cannot be combined'];
        yield 'missing collection class' => [InvalidCollectionData::class, DataHydrationException::class, 'does not exist'];
        yield 'variadic constructor' => [VariadicConstructorData::class, \InvalidArgumentException::class, 'variadic'];
        yield 'nested class met while reading the input' => [VariadicHolderData::class, DataHydrationException::class, 'variadic'];
        yield 'abstract class' => [AbstractPlainData::class, \Error::class, 'Cannot instantiate abstract class'];
    }

    /**
     * @param  class-string<BaseData>  $class
     * @param  class-string<\Throwable>  $exception
     */
    #[DataProvider('brokenClasses')]
    public function test_an_error_in_the_class_itself_is_thrown(string $class, string $exception, string $message): void
    {
        MetadataRegistry::flush();

        foreach ([1, 2] as $_) {
            try {
                $class::tryFrom(['nested' => ['tags' => 'a']]);
                $this->fail('Expected the class error to be thrown.');
            } catch (\Throwable $e) {
                $this->assertInstanceOf($exception, $e);
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_errors_raised_by_the_input_stay_null(): void
    {
        $this->assertNull(ScalarData::tryFrom(['union' => []]));
        $this->assertNull(ChargeData::tryFrom(['pan' => 'x', 'amount' => -1]));
        $this->assertSame(5, VariadicHolderData::tryFrom(['nested' => 5])?->nested);
    }
}
