<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Concerns\WireableData;
use StdOut\SimpleDataObjects\Support\ClassMetaFactory;
use StdOut\SimpleDataObjects\Tests\Fixtures\FakeLivewireWireable;
use StdOut\SimpleDataObjects\Tests\Fixtures\SensitiveCardData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Status;
use StdOut\SimpleDataObjects\Tests\Fixtures\WireableEventData;
use StdOut\SimpleDataObjects\Tests\Fixtures\WireableHiddenSensitiveData;
use StdOut\SimpleDataObjects\Tests\Fixtures\WireableSensitiveChildData;
use StdOut\SimpleDataObjects\Tests\Fixtures\WireableSensitiveData;

class WireableDataTest extends TestCase
{
    public function test_class_satisfies_the_wireable_contract_shape(): void
    {
        $event = WireableEventData::from([
            'name' => 'Conf',
            'startsAt' => '2024-06-01',
            'status' => 'active',
        ]);

        $this->assertInstanceOf(FakeLivewireWireable::class, $event);
    }

    public function test_to_livewire_matches_to_array(): void
    {
        $event = WireableEventData::from([
            'name' => 'Conf',
            'startsAt' => '2024-06-01',
            'status' => 'active',
        ]);

        $this->assertSame($event->toArray(), $event->toLivewire());
    }

    public function test_from_livewire_hydrates_like_from(): void
    {
        $payload = ['name' => 'Conf', 'startsAt' => '2024-06-01', 'status' => 'active'];

        $event = WireableEventData::fromLivewire($payload);

        $this->assertSame('Conf', $event->name);
        $this->assertSame('2024-06-01', $event->startsAt->format('Y-m-d'));
        $this->assertSame(Status::Active, $event->status);
    }

    public function test_round_trip_through_livewire_methods_preserves_casts(): void
    {
        $original = WireableEventData::from([
            'name' => 'Conf',
            'startsAt' => '2024-06-01',
            'status' => 'inactive',
        ]);

        $restored = WireableEventData::fromLivewire($original->toLivewire());

        $this->assertTrue($original->equals($restored));
        $this->assertSame(Status::Inactive, $restored->status);
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function classesExposingASensitiveField(): iterable
    {
        yield 'trait on the class' => [WireableSensitiveData::class, 'pan'];
        yield 'trait on a parent, through another trait' => [WireableSensitiveChildData::class, 'token'];
    }

    /** @param  class-string  $class */
    #[DataProvider('classesExposingASensitiveField')]
    public function test_a_visible_sensitive_field_is_rejected_at_metadata_build_time(string $class, string $field): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("{$class}: #[Sensitive] field '{$field}' would be readable in the browser through the Livewire snapshot — add #[Hidden] to it or drop the ".WireableData::class.' trait.');

        ClassMetaFactory::build($class);
    }

    public function test_hidden_sensitive_fields_are_allowed_and_stay_out_of_the_snapshot(): void
    {
        $data = WireableHiddenSensitiveData::from(['holder' => 'Alice', 'pan' => '4111111111111111', 'cvv' => '123']);

        $this->assertSame(['holder' => 'Alice'], $data->toLivewire());
    }

    public function test_a_visible_sensitive_field_is_allowed_without_the_trait(): void
    {
        $this->assertSame(['pan' => true, 'status' => true, 'cvv' => true], ClassMetaFactory::build(SensitiveCardData::class)->sensitiveFields);
    }
}
