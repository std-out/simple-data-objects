<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\RejectingHookData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveHookData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveHookHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveHookHybridData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveHookObjectsData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveHookPrivateSetChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveHookPromotedData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveMisconfiguredHookData;

class SensitiveSetHookTest extends TestCase
{
    private const array REJECTED = ['secret' => 'tok-4242'];

    protected function setUp(): void
    {
        MetadataRegistry::flush();
    }

    /** @return iterable<string, array{class-string<BaseData>, string}> */
    public static function hookedClasses(): iterable
    {
        yield 'without constructor' => [SensitiveHookData::class, 'secret'];
        yield 'extra property' => [SensitiveHookHybridData::class, 'secret'];
        yield 'inherited private(set)' => [SensitiveHookPrivateSetChildData::class, 'secret'];
        yield 'promoted property' => [SensitiveHookPromotedData::class, '$construct'];
    }

    /** @param class-string<BaseData> $class */
    #[DataProvider('hookedClasses')]
    public function test_results_do_not_echo_the_rejected_value(string $class, string $errorKey): void
    {
        $errors = [$errorKey => self::message($class)];

        $this->assertSame($errors, $class::fromResult(self::REJECTED)->errors());
        $this->assertSame($errors, $class::fromValidatedResult(self::REJECTED)->errors());
    }

    /** @param class-string<BaseData> $class */
    #[DataProvider('hookedClasses')]
    public function test_exceptions_do_not_echo_the_rejected_value(string $class): void
    {
        $valid = $class::from(['secret' => 'valid']);
        $this->assertSame('valid', $valid->secret);
        $this->assertSame('other', $valid->with(secret: 'other')->secret);

        $attempts = [
            static fn (): BaseData => $class::from(self::REJECTED),
            static fn (): BaseData => $class::fromValidated(self::REJECTED),
            static fn (): string => $class::fromLazy(self::REJECTED)->secret,
            static fn (): BaseData => $valid->with(secret: 'tok-4242'),
        ];

        foreach ($attempts as $attempt) {
            $e = self::thrownBy($attempt);

            $this->assertSame(self::message($class), $e->getMessage());
            $this->assertNull($e->getPrevious());
        }

        $this->assertNull($class::tryFrom(self::REJECTED));
    }

    public function test_a_nested_or_collected_object_does_not_echo_the_rejected_value(): void
    {
        $message = self::message(SensitiveHookData::class);

        $this->assertSame(['nested.secret' => $message], SensitiveHookHolderData::fromResult(['nested' => self::REJECTED])->errors());
        $this->assertSame(['items.0.secret' => $message], SensitiveHookHolderData::fromResult(['items' => [self::REJECTED]])->errors());
        $this->assertSame($message, self::thrownBy(static fn (): BaseData => SensitiveHookHolderData::from(['nested' => self::REJECTED]))->getMessage());
        $this->assertSame($message, self::thrownBy(static fn (): BaseData => SensitiveHookHolderData::from(['items' => [self::REJECTED]]))->getMessage());
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function objectFields(): iterable
    {
        yield 'nested' => ['nested', ['nested' => ['token' => 'tok-4242']]];
        yield 'collection' => ['items', ['items' => [['token' => 'tok-4242']]]];
        yield 'flattened' => ['flat', ['token' => 'tok-4242']];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('objectFields')]
    public function test_a_sensitive_object_field_does_not_echo_the_rejected_value(string $field, array $input): void
    {
        $message = self::message(SensitiveHookObjectsData::class, $field);

        $this->assertSame([$field => $message], SensitiveHookObjectsData::fromResult($input)->errors());
        $this->assertSame($message, self::thrownBy(static fn (): BaseData => SensitiveHookObjectsData::from($input))->getMessage());
        $this->assertTrue(SensitiveHookObjectsData::fromResult([])->ok());
    }

    public function test_a_hook_of_a_field_that_is_not_sensitive_reports_an_escaped_message(): void
    {
        $this->assertSame(['label' => "Rejected\\n'tok-4242'."], RejectingHookData::fromResult(['label' => 'tok-4242'])->errors());
        $this->assertSame(['flat' => "Rejected 'tok-4242'."], RejectingHookData::fromResult(['label' => 'ok', 'token' => 'tok-4242'])->errors());
        $this->assertSame("Rejected\n'tok-4242'.", self::thrownBy(static fn (): BaseData => RejectingHookData::from(['label' => 'ok'])->with(label: 'tok-4242'), \DomainException::class)->getMessage());
    }

    public function test_an_error_in_a_data_class_met_by_the_hook_is_thrown_without_the_value(): void
    {
        foreach (['from', 'tryFrom', 'fromResult'] as $factory) {
            $message = self::thrownBy(static fn (): mixed => SensitiveMisconfiguredHookData::$factory(self::REJECTED))->getMessage();

            $this->assertStringStartsWith("Cannot hydrate sensitive field 'secret' of ".SensitiveMisconfiguredHookData::class.': ', $message);
            $this->assertStringNotContainsString('tok-4242', $message);
        }
    }

    public function test_stack_traces_do_not_hold_the_original_exception(): void
    {
        $ignoreArgs = ini_set('zend.exception_ignore_args', '0');

        try {
            $traces = array_map(
                static fn (\Closure $attempt): string => print_r(self::thrownBy($attempt)->getTrace(), true),
                [
                    static fn (): BaseData => SensitiveHookData::from(self::REJECTED),
                    static fn (): BaseData => SensitiveHookData::from(['secret' => 'valid'])->with(secret: 'tok-4242'),
                    static fn (): BaseData => SensitiveMisconfiguredHookData::from(self::REJECTED),
                    static fn (): BaseData => SensitiveHookPromotedData::from(self::REJECTED),
                    static fn (): BaseData => SensitiveHookPromotedData::from(['secret' => 'valid'])->with(secret: 'tok-4242'),
                    static fn (): string => SensitiveHookPromotedData::fromLazy(self::REJECTED)->secret,
                ],
            );
        } finally {
            ini_set('zend.exception_ignore_args', (string) $ignoreArgs);
        }

        foreach ($traces as $trace) {
            $this->assertStringNotContainsString('DomainException', $trace);
            $this->assertStringNotContainsString("Rejected\n", $trace);
        }
    }

    /**
     * @param  class-string<\Throwable>  $type
     */
    private static function thrownBy(\Closure $attempt, string $type = DataHydrationException::class): \Throwable
    {
        try {
            $attempt();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);

            return $e;
        }

        self::fail("Expected {$type}.");
    }

    /** @param class-string $class */
    private static function message(string $class, string $field = 'secret'): string
    {
        return "Invalid value for sensitive field '{$field}' of {$class}.";
    }
}
