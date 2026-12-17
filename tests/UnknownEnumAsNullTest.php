<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as ValidatorFactory;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\LenientApiData;
use StdOut\SimpleDataObjects\Tests\Fixtures\LenientOrderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\LenientPaymentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Priority;
use StdOut\SimpleDataObjects\Tests\Fixtures\Status;
use StdOut\SimpleDataObjects\Tests\Fixtures\StrictOrderData;

class UnknownEnumAsNullTest extends TestCase
{
    private ?string $cacheDir = null;

    protected function setUp(): void
    {
        MetadataRegistry::flush();
    }

    protected function tearDown(): void
    {
        MetadataRegistry::setUnknownEnum('throw');

        if ($this->cacheDir !== null) {
            MetadataRegistry::setStoragePath($this->cacheDir);
            MetadataRegistry::clearCache();
            MetadataRegistry::setStoragePath('');
            @rmdir($this->cacheDir);
        }

        MetadataRegistry::flush();
    }

    public function test_default_mode_throws_on_unknown_value_of_nullable_enum(): void
    {
        $this->assertFalse(MetadataRegistry::unknownEnumAsNull());

        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessage("Invalid value 'refunded' for field 'status'");

        StrictOrderData::from(['status' => 'refunded']);
    }

    public function test_attribute_turns_unknown_value_into_null(): void
    {
        $this->assertNull(LenientOrderData::from(['status' => 'refunded'])->status);
    }

    public function test_attribute_applies_to_pure_enums(): void
    {
        $this->assertNull(LenientOrderData::from(['priority' => 'Urgent'])->priority);
        $this->assertSame(Priority::High, LenientOrderData::from(['priority' => 'High'])->priority);
    }

    public function test_attribute_is_inherited_from_an_abstract_base_class(): void
    {
        $this->assertTrue(is_subclass_of(LenientOrderData::class, LenientApiData::class));
        $this->assertSame([], (new \ReflectionClass(LenientOrderData::class))->getAttributes());
        $this->assertTrue(MetadataRegistry::get(LenientOrderData::class)->parameters[0]->unknownEnumAsNull);
    }

    public function test_attribute_keeps_known_values_and_null(): void
    {
        $this->assertSame(Status::Inactive, LenientOrderData::from(['status' => 'inactive'])->status);
        $this->assertSame(Status::Active, LenientOrderData::from(['status' => Status::Active])->status);
        $this->assertNull(LenientOrderData::from(['status' => null])->status);
    }

    public function test_scalar_member_of_a_union_keeps_the_unknown_value(): void
    {
        $this->assertSame('refunded', LenientOrderData::from(['label' => 'refunded'])->label);
        $this->assertSame(Status::Active, LenientOrderData::from(['label' => 'active'])->label);
    }

    public function test_attribute_still_throws_for_non_nullable_enum(): void
    {
        $this->assertFalse(MetadataRegistry::get(LenientOrderData::class)->parameters[1]->unknownEnumAsNull);

        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessage("field 'state'");

        LenientOrderData::from(['state' => 'refunded']);
    }

    public function test_global_null_mode_still_throws_for_non_nullable_enum(): void
    {
        MetadataRegistry::setUnknownEnum('null');

        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessage("field 'state'");

        StrictOrderData::from(['state' => 'refunded']);
    }

    public function test_explicit_cast_wins_over_attribute(): void
    {
        $this->assertSame(Status::Inactive, LenientOrderData::from(['castStatus' => 'refunded'])->castStatus);
        $this->assertFalse(MetadataRegistry::get(LenientOrderData::class)->parameters[3]->unknownEnumAsNull);
    }

    public function test_explicit_cast_wins_over_global_mode(): void
    {
        MetadataRegistry::setUnknownEnum('null');

        $this->assertSame(Status::Inactive, LenientOrderData::from(['castStatus' => 'refunded'])->castStatus);
    }

    public function test_global_null_mode_turns_unknown_value_into_null(): void
    {
        MetadataRegistry::setUnknownEnum('null');

        $order = StrictOrderData::from(['status' => 'refunded']);

        $this->assertNull($order->status);
        $this->assertSame(Status::Active, StrictOrderData::from(['status' => 'active'])->status);
        $this->assertNull(StrictOrderData::from(['status' => null])->status);
    }

    public function test_global_mode_can_be_switched_back_to_throw(): void
    {
        MetadataRegistry::setUnknownEnum('null');
        $this->assertNull(StrictOrderData::from(['status' => 'refunded'])->status);

        MetadataRegistry::setUnknownEnum('throw');

        $this->expectException(DataHydrationException::class);

        StrictOrderData::from(['status' => 'refunded']);
    }

    public function test_attribute_wins_over_global_throw(): void
    {
        MetadataRegistry::setUnknownEnum('throw');

        $this->assertNull(LenientOrderData::from(['status' => 'refunded'])->status);
    }

    public function test_invalid_mode_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown enum mode 'ignore': expected 'throw' or 'null'.");

        MetadataRegistry::setUnknownEnum('ignore');
    }

    public function test_nested_class_follows_its_own_attribute_not_the_parents(): void
    {
        $this->expectException(DataHydrationException::class);
        $this->expectExceptionMessage("field 'status'");

        LenientOrderData::from(['line' => ['status' => 'refunded']]);
    }

    public function test_collection_items_follow_their_own_attribute_not_the_parents(): void
    {
        $this->expectException(DataHydrationException::class);

        LenientOrderData::from(['lines' => [['status' => 'refunded']]]);
    }

    public function test_nested_class_with_attribute_under_a_strict_parent(): void
    {
        $order = StrictOrderData::from([
            'line' => ['status' => 'refunded'],
            'lines' => [['status' => 'active'], ['status' => 'refunded']],
        ]);

        $this->assertNull($order->line?->status);
        $this->assertSame(Status::Active, $order->lines?->first()?->status);
        $this->assertNull($order->lines?->last()?->status);
    }

    public function test_strict_parent_still_throws_for_its_own_field(): void
    {
        $this->expectException(DataHydrationException::class);

        StrictOrderData::from(['status' => 'refunded', 'line' => ['status' => 'refunded']]);
    }

    public function test_global_mode_applies_to_nested_classes_and_collection_items(): void
    {
        MetadataRegistry::setUnknownEnum('null');

        $order = LenientOrderData::from([
            'line' => ['status' => 'refunded'],
            'lines' => [['status' => 'refunded']],
        ]);

        $this->assertNull($order->line?->status);
        $this->assertNull($order->lines?->first()?->status);
    }

    public function test_try_from(): void
    {
        $this->assertNull(LenientOrderData::tryFrom(['status' => 'refunded'])?->status);
        $this->assertNull(StrictOrderData::tryFrom(['status' => 'refunded']));

        MetadataRegistry::setUnknownEnum('null');

        $this->assertInstanceOf(StrictOrderData::class, StrictOrderData::tryFrom(['status' => 'refunded']));
    }

    public function test_from_result(): void
    {
        $lenient = LenientOrderData::fromResult(['status' => 'refunded', 'line' => ['status' => 'refunded']]);

        $this->assertFalse($lenient->ok());
        $this->assertSame(['line.status'], array_keys($lenient->errors()));

        $strict = StrictOrderData::fromResult(['status' => 'refunded', 'lines' => [['status' => 'refunded']]]);

        $this->assertFalse($strict->ok());
        $this->assertSame(['status'], array_keys($strict->errors()));

        MetadataRegistry::setUnknownEnum('null');

        $this->assertNull(StrictOrderData::fromResult(['status' => 'refunded'])->value()->status);
    }

    public function test_with(): void
    {
        $this->assertNull(LenientOrderData::from(['status' => 'active'])->with(status: 'refunded')->status);

        $strict = StrictOrderData::from(['status' => 'active']);

        try {
            $strict->with(status: 'refunded');
            $this->fail('Expected DataHydrationException');
        } catch (DataHydrationException) {
        }

        MetadataRegistry::setUnknownEnum('null');

        $this->assertNull($strict->with(status: 'refunded')->status);
    }

    public function test_from_lazy(): void
    {
        $this->assertNull(LenientOrderData::fromLazy(['status' => 'refunded'])->status);

        MetadataRegistry::setUnknownEnum('null');

        $this->assertNull(StrictOrderData::fromLazy(['status' => 'refunded'])->status);
    }

    public function test_validated_entry_points(): void
    {
        BaseData::setValidatorFactory(new ValidatorFactory(new Translator(new ArrayLoader, 'en')));

        $this->assertNull(LenientOrderData::fromValidated(['status' => 'refunded'])->status);
        $this->assertNull(LenientOrderData::fromValidatedResult(['status' => 'refunded'])->value()->status);
        $this->assertFalse(StrictOrderData::fromValidatedResult(['status' => 'refunded'])->ok());

        MetadataRegistry::setUnknownEnum('null');

        $this->assertNull(StrictOrderData::fromValidated(['status' => 'refunded'])->status);
        $this->assertNull(StrictOrderData::fromValidatedResult(['status' => 'refunded'])->value()->status);
    }

    public function test_constructorless_class_with_attribute(): void
    {
        $payment = LenientPaymentData::from(['status' => 'refunded', 'reference' => 'PAY-1']);

        $this->assertNull($payment->status);
        $this->assertSame('PAY-1', $payment->reference);
        $this->assertFalse(MetadataRegistry::get(LenientPaymentData::class)->parameters[1]->unknownEnumAsNull);
    }

    public function test_global_mode_change_applies_to_persisted_hydrators_without_clearing_the_cache(): void
    {
        $this->useCacheDir();

        $this->assertNull(StrictOrderData::tryFrom(['status' => 'refunded']));
        $this->assertTrue(MetadataRegistry::isPersisted(StrictOrderData::class));
        $file = $this->cacheFile(StrictOrderData::class);
        $persisted = file_get_contents($file);

        MetadataRegistry::flush();
        MetadataRegistry::setUnknownEnum('null');

        $this->assertNull(StrictOrderData::from(['status' => 'refunded'])->status);
        $this->assertSame($persisted, file_get_contents($file));
    }

    public function test_attribute_survives_the_persisted_cache(): void
    {
        $this->useCacheDir();

        LenientOrderData::from([]);
        $this->assertStringContainsString("'unknownEnumAsNull' => true", (string) file_get_contents($this->cacheFile(LenientOrderData::class)));

        MetadataRegistry::flush();

        $this->assertNull(LenientOrderData::from(['status' => 'refunded'])->status);
    }

    private function useCacheDir(): void
    {
        $this->cacheDir = sys_get_temp_dir().'/sdo_unknown_enum_'.uniqid();
        mkdir($this->cacheDir, 0755, true);
        MetadataRegistry::setStoragePath($this->cacheDir);
    }

    private function cacheFile(string $class): string
    {
        return $this->cacheDir.'/'.hash('sha256', $class).'.meta.php';
    }
}
