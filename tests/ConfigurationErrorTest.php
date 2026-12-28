<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Tests\Fixtures\AbstractHybridData;
use StdOut\SimpleDataObjects\Tests\Fixtures\AbstractNamedData;
use StdOut\SimpleDataObjects\Tests\Fixtures\AbstractPlainData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ConflictCollectionCastData;
use StdOut\SimpleDataObjects\Tests\Fixtures\MisconfiguredFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\MisconfiguredHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\MisconfiguredHookData;
use StdOut\SimpleDataObjects\Tests\Fixtures\MisconfiguredPipedData;
use StdOut\SimpleDataObjects\Tests\Fixtures\MisconfiguredPipedFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveMisconfiguredData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveMisconfiguredFlattenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;
use StdOut\SimpleDataObjects\Tests\Fixtures\VariadicConstructorData;

class ConfigurationErrorTest extends TestCase
{
    private const string SECRET = 'top-secret-value';

    /** @return iterable<string, array{class-string<BaseData>, array<string, mixed>, string}> */
    public static function misconfigured(): iterable
    {
        $nested = ['tags' => self::SECRET];

        yield 'conflicting attributes' => [ConflictCollectionCastData::class, [], 'cannot be combined'];
        yield 'variadic constructor' => [VariadicConstructorData::class, $nested, 'variadic'];
        yield 'abstract class' => [AbstractPlainData::class, [], 'Cannot instantiate abstract class'];
        yield 'abstract class with a constructor' => [AbstractNamedData::class, ['name' => self::SECRET], 'Cannot instantiate abstract class'];
        yield 'abstract class with a constructor and a property' => [AbstractHybridData::class, ['name' => self::SECRET], 'Cannot instantiate abstract class'];
        yield 'nested class' => [MisconfiguredHolderData::class, ['name' => 'Al', 'nested' => $nested], "'nested'"];
        yield 'collection class' => [MisconfiguredHolderData::class, ['name' => 'Al', 'items' => [$nested]], "'items'"];
        yield 'nested abstract class' => [MisconfiguredHolderData::class, ['name' => 'Al', 'abstract' => $nested], "'abstract'"];
        yield 'flattened class' => [MisconfiguredFlattenData::class, $nested, "'nested'"];
        yield 'class used by a pipe on a flattened property' => [MisconfiguredPipedFlattenData::class, ['name' => self::SECRET], "'user'"];
        yield 'sensitive nested class' => [SensitiveMisconfiguredData::class, ['nested' => $nested], "sensitive field 'nested'"];
        yield 'sensitive collection class' => [SensitiveMisconfiguredData::class, ['items' => [$nested]], "sensitive field 'items'"];
        yield 'sensitive nested abstract class' => [SensitiveMisconfiguredData::class, ['abstract' => $nested], "sensitive field 'abstract'"];
        yield 'sensitive inside sensitive' => [SensitiveMisconfiguredData::class, ['inner' => ['nested' => $nested]], "sensitive field 'inner'"];
        yield 'sensitive flattened class' => [SensitiveMisconfiguredFlattenData::class, $nested, "sensitive field 'nested'"];
    }

    /**
     * @param  class-string<BaseData>  $class
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('misconfigured')]
    public function test_every_factory_throws_the_same_error_without_the_input(string $class, array $input, string $message): void
    {
        $messages = [];

        foreach (['from', 'tryFrom', 'fromResult', 'fromValidated', 'fromValidatedResult'] as $method) {
            try {
                $class::$method($input);
                $this->fail("Expected {$method}() to throw.");
            } catch (\Exception|\Error $e) {
                $this->assertStringContainsString($message, $e->getMessage());
                $this->assertFalse(self::holdsSecret($e));
                $messages[$method] = [$e::class, $e->getMessage()];
            }
        }

        $this->assertCount(1, array_unique($messages, SORT_REGULAR));
    }

    public function test_a_redacted_error_keeps_only_the_reason(): void
    {
        try {
            SensitiveMisconfiguredData::tryFrom(['nested' => ['tags' => self::SECRET]]);
            $this->fail('Expected the class error to be thrown.');
        } catch (DataHydrationException $e) {
            $this->assertNull($e->getPrevious());
            $this->assertSame(
                "Cannot hydrate sensitive field 'nested' of ".SensitiveMisconfiguredData::class.': '.VariadicConstructorData::class
                    .': variadic constructor parameters cannot be hydrated — declare an array parameter instead, or create the object with new.',
                $e->getMessage(),
            );
        }
    }

    /** @return iterable<string, array{class-string<BaseData>, array<string, mixed>, string}> */
    public static function misconfiguredHelpers(): iterable
    {
        yield 'class used by a class pipe' => [MisconfiguredPipedData::class, ['name' => self::SECRET], 'variadic'];
        yield 'class used by a property pipe' => [MisconfiguredHolderData::class, ['name' => 'Al', 'piped' => self::SECRET], "'piped'"];
        yield 'class used by a pipe on a sensitive property' => [SensitiveMisconfiguredData::class, ['piped' => self::SECRET], "sensitive field 'piped'"];
        yield 'class used by a set hook' => [MisconfiguredHookData::class, ['name' => 'Al', 'tag' => self::SECRET], 'variadic'];
    }

    /**
     * @param  class-string<BaseData>  $class
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('misconfiguredHelpers')]
    public function test_a_misconfigured_class_used_by_a_pipe_or_a_hook_is_thrown(string $class, array $input, string $message): void
    {
        foreach (['from', 'tryFrom', 'fromResult'] as $method) {
            try {
                $class::$method($input);
                $this->fail("Expected {$method}() to throw.");
            } catch (DataHydrationException|\InvalidArgumentException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
                $this->assertFalse(self::holdsSecret($e));
            }
        }
    }

    public function test_input_that_meets_a_misconfigured_class_while_it_is_read_throws(): void
    {
        $input = new class implements \IteratorAggregate
        {
            public function getIterator(): \Generator
            {
                yield 'name' => VariadicConstructorData::from([]);
            }
        };

        foreach (['tryFrom', 'fromResult', 'fromValidatedResult'] as $method) {
            try {
                UserData::$method($input);
                $this->fail("Expected {$method}() to throw.");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('variadic', $e->getMessage());
            }
        }

        $this->expectException(\InvalidArgumentException::class);

        MisconfiguredHolderData::fromValidatedResult(['name' => 'Al', 'items' => $input]);
    }

    public function test_errors_in_the_input_of_such_a_class_are_still_collected(): void
    {
        $this->assertSame(['name'], array_keys(MisconfiguredHolderData::fromResult([])->errors()));
        $this->assertSame(
            ['nested' => "Invalid value for sensitive field 'nested' of ".SensitiveMisconfiguredData::class.'.'],
            SensitiveMisconfiguredData::fromResult(['nested' => self::SECRET])->errors(),
        );
        $this->assertTrue(MisconfiguredHolderData::fromValidatedResult(['name' => 'Al'])->ok());
    }

    private static function holdsSecret(\Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if (str_contains($current->getMessage(), self::SECRET)) {
                return true;
            }

            foreach ($current->getTrace() as $frame) {
                if (($frame['class'] ?? null) === self::class) {
                    break;
                }

                $args = $frame['args'] ?? [];
                $found = false;
                array_walk_recursive($args, static function (mixed $arg) use (&$found): void {
                    $found = $found || (is_string($arg) && str_contains($arg, self::SECRET));
                });

                if ($found) {
                    return true;
                }
            }
        }

        return false;
    }
}
