<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Casts\DateTimeCast;
use StdOut\SimpleDataObjects\Casts\DateTimeImmutableCast;
use StdOut\SimpleDataObjects\Casts\EnumCast;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Tests\Fixtures\EventData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Level;
use StdOut\SimpleDataObjects\Tests\Fixtures\PaymentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Status;
use StdOut\SimpleDataObjects\Tests\Fixtures\StatusCode;
use StdOut\SimpleDataObjects\Tests\Fixtures\UtcEventData;

class CastsTest extends TestCase
{
    public function test_datetime_cast_hydrates_string_to_datetime(): void
    {
        $event = EventData::from(['name' => 'Conference', 'startsAt' => '2024-06-01']);

        $this->assertInstanceOf(DateTime::class, $event->startsAt);
        $this->assertSame('2024-06-01', $event->startsAt->format('Y-m-d'));
    }

    public function test_datetime_cast_serializes_to_output_format(): void
    {
        $event = EventData::from(['name' => 'Conference', 'startsAt' => '2024-06-01']);

        $this->assertSame('2024-06-01', $event->toArray()['startsAt']);
    }

    public function test_datetime_cast_json_schema_with_default_atom_format(): void
    {
        $this->assertSame(
            ['type' => 'string', 'format' => 'date-time'],
            (new DateTimeCast)->jsonSchema(),
        );
    }

    public function test_datetime_cast_json_schema_with_custom_format(): void
    {
        $this->assertSame(
            ['type' => 'string'],
            (new DateTimeCast('Y-m-d'))->jsonSchema(),
        );
    }

    public function test_datetime_cast_passes_through_existing_datetime(): void
    {
        $dt = new DateTime('2024-06-01');
        $event = EventData::from(['name' => 'Conference', 'startsAt' => $dt]);

        $this->assertSame($dt, $event->startsAt);
    }

    public function test_datetime_cast_with_custom_input_format(): void
    {
        $cast = new DateTimeCast('Y-m-d', 'd/m/Y');
        $dt = $cast->get('15/06/2024');

        $this->assertInstanceOf(DateTime::class, $dt);
        $this->assertSame('2024-06-15', $dt->format('Y-m-d'));
    }

    public function test_datetime_cast_invalid_format_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DateTimeCast('Y-m-d', 'd/m/Y'))->get('not-a-date');
    }

    public function test_datetime_cast_null_returns_null(): void
    {
        $this->assertNull((new DateTimeCast)->get(null));
        $this->assertNull((new DateTimeCast)->set(null));
    }

    public function test_datetime_immutable_cast_hydrates_to_immutable(): void
    {
        $event = EventData::from([
            'name' => 'Conference',
            'startsAt' => '2024-06-01',
            'publishedAt' => '2024-05-01T10:00:00+00:00',
        ]);

        $this->assertInstanceOf(DateTimeImmutable::class, $event->publishedAt);
    }

    public function test_datetime_immutable_cast_serializes_to_atom(): void
    {
        $event = EventData::from([
            'name' => 'Conference',
            'startsAt' => '2024-06-01',
            'publishedAt' => '2024-05-01T10:00:00+00:00',
        ]);

        $this->assertStringContainsString('2024-05-01', $event->toArray()['publishedAt']);
    }

    public function test_datetime_immutable_cast_nullable_field(): void
    {
        $event = EventData::from(['name' => 'Conference', 'startsAt' => '2024-06-01']);

        $this->assertNull($event->publishedAt);
        $this->assertNull($event->toArray()['publishedAt']);
    }

    public function test_datetime_immutable_cast_converts_mutable(): void
    {
        $cast = new DateTimeImmutableCast('Y-m-d');
        $result = $cast->get(new DateTime('2024-06-01'));

        $this->assertInstanceOf(DateTimeImmutable::class, $result);
    }

    public function test_enum_cast_with_valid_value(): void
    {
        $payment = PaymentData::from(['amount' => 100, 'status' => 'active']);

        $this->assertSame(Status::Active, $payment->status);
    }

    public function test_enum_cast_falls_back_to_default_on_unknown_value(): void
    {
        $payment = PaymentData::from(['amount' => 100, 'status' => 'unknown']);

        $this->assertSame(Status::Inactive, $payment->status);
    }

    public function test_enum_cast_falls_back_to_default_on_null(): void
    {
        $cast = new EnumCast(Status::class, Status::Inactive);

        $this->assertSame(Status::Inactive, $cast->get(null));
    }

    public function test_enum_cast_without_default_turns_unknown_values_into_null(): void
    {
        $this->assertNull(new EnumCast(Status::class)->get('bogus'));
    }

    public function test_enum_cast_passes_through_existing_enum(): void
    {
        $cast = new EnumCast(Status::class, Status::Inactive);

        $this->assertSame(Status::Active, $cast->get(Status::Active));
    }

    public function test_enum_cast_serializes_to_value(): void
    {
        $payment = PaymentData::from(['amount' => 100, 'status' => 'active']);

        $this->assertSame('active', $payment->toArray()['status']);
    }

    public function test_datetime_cast_with_timezone(): void
    {
        $cast = new DateTimeCast('Y-m-d H:i', null, 'Europe/Kyiv');
        $dt = $cast->get('2024-06-01 12:00:00');

        $this->assertSame('Europe/Kyiv', $dt->getTimezone()->getName());
    }

    public function test_datetime_cast_accepts_datetimezone_object_in_constructor(): void
    {
        $cast = new DateTimeCast('Y-m-d', null, new DateTimeZone('Europe/Kyiv'));
        $dt = $cast->get('2024-06-01');

        $this->assertSame('Europe/Kyiv', $dt->getTimezone()->getName());
    }

    public function test_datetime_cast_converts_datetime_immutable_to_mutable(): void
    {
        $immutable = new DateTimeImmutable('2024-06-01');
        $cast = new DateTimeCast('Y-m-d');
        $result = $cast->get($immutable);

        $this->assertInstanceOf(DateTime::class, $result);
        $this->assertSame('2024-06-01', $result->format('Y-m-d'));
    }

    public function test_datetime_cast_set_with_string_value(): void
    {
        $cast = new DateTimeCast('Y-m-d');
        $result = $cast->set('2024-06-01');

        $this->assertSame('2024-06-01', $result);
    }

    public function test_datetime_immutable_cast_get_null_returns_null(): void
    {
        $this->assertNull((new DateTimeImmutableCast)->get(null));
    }

    public function test_datetime_immutable_cast_passes_through_immutable_instance(): void
    {
        $dt = new DateTimeImmutable('2024-06-01');
        $result = (new DateTimeImmutableCast)->get($dt);

        $this->assertSame($dt, $result);
    }

    public function test_datetime_immutable_cast_with_custom_input_format(): void
    {
        $cast = new DateTimeImmutableCast('Y-m-d', 'd/m/Y');
        $dt = $cast->get('15/06/2024');

        $this->assertInstanceOf(DateTimeImmutable::class, $dt);
        $this->assertSame('2024-06-15', $dt->format('Y-m-d'));
    }

    public function test_datetime_immutable_cast_invalid_input_format_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DateTimeImmutableCast('Y-m-d', 'd/m/Y'))->get('not-a-date');
    }

    public function test_datetime_immutable_cast_accepts_datetimezone_object(): void
    {
        $cast = new DateTimeImmutableCast('Y-m-d', null, new DateTimeZone('UTC'));
        $dt = $cast->get('2024-06-01');

        $this->assertSame('UTC', $dt->getTimezone()->getName());
    }

    public function test_datetime_immutable_cast_set_with_string_value(): void
    {
        $cast = new DateTimeImmutableCast('Y-m-d');
        $result = $cast->set('2024-06-01');

        $this->assertSame('2024-06-01', $result);
    }

    /** @return iterable<string, array{CastsValue}> */
    public static function castsWithTimeButNoOffset(): iterable
    {
        yield 'DateTimeCast with timezone' => [new DateTimeCast('Y-m-d H:i:s', timezone: 'UTC')];
        yield 'DateTimeImmutableCast with timezone' => [new DateTimeImmutableCast('Y-m-d H:i:s', timezone: 'UTC')];
        yield 'DateTimeImmutableCast with input format' => [new DateTimeImmutableCast('d.m.Y H:i', 'd.m.Y H:i', 'America/New_York')];
        yield 'DateTimeImmutableCast without timezone' => [new DateTimeImmutableCast('Y-m-d H:i:s')];
    }

    #[DataProvider('castsWithTimeButNoOffset')]
    public function test_a_format_without_offset_round_trips_the_moment(CastsValue $cast): void
    {
        $value = new DateTimeImmutable('2025-06-15T12:00:00+03:00');

        $this->assertEquals($value, $cast->get($cast->set($value)));
    }

    public function test_a_format_without_offset_is_written_in_the_cast_timezone(): void
    {
        $this->assertSame('2025-06-15 09:00:00', (new DateTimeImmutableCast('Y-m-d H:i:s', timezone: 'UTC'))->set('2025-06-15T12:00:00+03:00'));
        $this->assertSame('2025-06-15 12:00', (new DateTimeCast('Y-m-d H:i', timezone: 'Europe/Kyiv'))->set(new DateTime('2025-06-15T09:00:00Z')));
    }

    public function test_without_a_timezone_the_default_timezone_is_used(): void
    {
        $default = date_default_timezone_get();
        date_default_timezone_set('Europe/Kyiv');

        try {
            $this->assertSame('15:00', (new DateTimeCast('H:i'))->set('2025-06-15T12:00:00Z'));
        } finally {
            date_default_timezone_set($default);
        }
    }

    public function test_setting_a_mutable_value_leaves_it_unchanged(): void
    {
        $value = new DateTime('2025-06-15T12:00:00+03:00');

        (new DateTimeCast('Y-m-d H:i:s', timezone: 'UTC'))->set($value);

        $this->assertSame('+03:00', $value->getTimezone()->getName());
    }

    /** @return iterable<string, array{string, string}> */
    public static function formatsThatKeepTheValueOffset(): iterable
    {
        yield 'ATOM' => [DateTimeInterface::ATOM, '2025-06-15T12:00:00+03:00'];
        yield 'offset without colon' => ['Y-m-d H:i O', '2025-06-15 12:00 +0300'];
        yield 'ISO 8601' => ['c', '2025-06-15T12:00:00+03:00'];
        yield 'timestamp' => ['U', '1749978000'];
        yield 'date only' => ['Y-m-d', '2025-06-15'];
        yield 'escaped time characters' => ['Y-m-d \\H\\i', '2025-06-15 Hi'];
    }

    #[DataProvider('formatsThatKeepTheValueOffset')]
    public function test_formats_with_an_offset_or_without_a_time_keep_the_value_as_given(string $format, string $expected): void
    {
        $this->assertSame($expected, (new DateTimeImmutableCast($format, timezone: 'UTC'))->set('2025-06-15T12:00:00+03:00'));
    }

    public function test_round_trip_through_a_data_class_keeps_the_moment(): void
    {
        $a = UtcEventData::from(['at' => '2025-06-15T12:00:00+03:00']);

        $this->assertSame(['at' => '2025-06-15 09:00:00'], $a->toArray());
        $this->assertEquals($a->at, UtcEventData::from($a->toArray())->at);
    }

    public function test_enum_cast_reads_a_scalar_of_the_other_backing_type(): void
    {
        $this->assertSame(Level::High, (new EnumCast(Level::class, Level::Low))->get('2'));
        $this->assertSame(StatusCode::NotFound, (new EnumCast(StatusCode::class))->get(404));
    }

    public function test_enum_cast_falls_back_to_default_on_a_value_of_the_other_type(): void
    {
        $this->assertSame(Level::Low, (new EnumCast(Level::class, Level::Low))->get('bogus'));
        $this->assertSame(Status::Inactive, (new EnumCast(Status::class, Status::Inactive))->get(5));
        $this->assertNull((new EnumCast(Level::class))->get([2]));
    }

    /** @return iterable<string, array{CastsValue}> */
    public static function castsWithInputFormat(): iterable
    {
        yield 'DateTimeCast' => [new DateTimeCast('Y-m-d', 'd/m/Y')];
        yield 'DateTimeImmutableCast' => [new DateTimeImmutableCast('Y-m-d', 'd/m/Y')];
    }

    #[DataProvider('castsWithInputFormat')]
    public function test_a_cast_with_an_input_format_reads_its_own_output(CastsValue $cast): void
    {
        $this->assertSame('2025-06-15', $cast->set($cast->get($cast->set($cast->get('15/06/2025')))));
    }

    /** @return iterable<string, array{string}> */
    public static function datesThatDoNotExist(): iterable
    {
        yield 'day past the month end' => ['31/02/2025'];
        yield 'month and day out of range' => ['99/99/2025'];
    }

    #[DataProvider('datesThatDoNotExist')]
    public function test_an_input_format_rejects_a_date_that_does_not_exist(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DateTimeCast('Y-m-d', 'd/m/Y'))->get($value);
    }

    public function test_fields_an_input_format_leaves_out_are_zero_not_the_current_time(): void
    {
        $this->assertSame('2025-06-15 00:00:00', (new DateTimeImmutableCast('Y-m-d H:i:s', 'Y-m-d'))->get('2025-06-15')->format('Y-m-d H:i:s'));
        $this->assertSame('1970-01-01 10:30', (new DateTimeCast('Y-m-d H:i', 'H:i'))->get('10:30')->format('Y-m-d H:i'));
    }

    public function test_an_input_format_with_its_own_reset_is_used_as_given(): void
    {
        $this->assertSame('2025-06-15 00:00:00', (new DateTimeImmutableCast('Y-m-d H:i:s', 'Y-m-d|'))->get('2025-06-15')->format('Y-m-d H:i:s'));
    }

    public function test_without_an_input_format_the_output_format_is_read_first(): void
    {
        $cast = new DateTimeImmutableCast('d/m/Y');

        $this->assertSame('2025-06-05', $cast->get('05/06/2025')->format('Y-m-d'));
        $this->assertSame('2025-06-15', $cast->get('2025-06-15T12:00:00Z')->format('Y-m-d'));
    }

    public function test_an_unparseable_value_without_an_input_format_throws_invalid_argument(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DateTimeCast('Y-m-d'))->get('garbage');
    }

    /** @return iterable<string, array{class-string<DateTimeCast|DateTimeImmutableCast>}> */
    public static function dateCasts(): iterable
    {
        yield 'DateTimeCast' => [DateTimeCast::class];
        yield 'DateTimeImmutableCast' => [DateTimeImmutableCast::class];
    }

    /** @param  class-string<DateTimeCast|DateTimeImmutableCast>  $cast */
    #[DataProvider('dateCasts')]
    public function test_date_casts_reject_a_blank_string(string $cast): void
    {
        foreach ([new $cast, new $cast('Y-m-d', 'd/m/Y'), new $cast(strict: true)] as $instance) {
            foreach (['', '   ', "\t\n"] as $value) {
                $this->assertRejects($instance, $value);
            }
        }
    }

    /** @param  class-string<DateTimeCast|DateTimeImmutableCast>  $cast */
    #[DataProvider('dateCasts')]
    public function test_strict_date_casts_accept_only_their_formats(string $cast): void
    {
        $strict = new $cast('Y-m-d', strict: true);

        foreach (['tomorrow', '+10 years', '@1700000000', '2025-06-15T12:00:00Z'] as $value) {
            $this->assertInstanceOf(DateTimeInterface::class, (new $cast('Y-m-d'))->get($value));
            $this->assertRejects($strict, $value, 'Cannot parse "'.$value.'" using format "Y-m-d".');
        }

        $this->assertSame('2025-06-15', $strict->set($strict->get('2025-06-15')));

        $withInputFormat = new $cast('Y-m-d', 'd/m/Y', strict: true);

        $this->assertSame('2025-06-15', $withInputFormat->set($withInputFormat->get('15/06/2025')));
        $this->assertSame('2025-06-15', $withInputFormat->set($withInputFormat->get('2025-06-15')));
        $this->assertRejects($withInputFormat, 'tomorrow', 'Cannot parse "tomorrow" using format "d/m/Y".');
    }

    /** @param  class-string<DateTimeCast|DateTimeImmutableCast>  $cast */
    #[DataProvider('dateCasts')]
    public function test_strict_survives_the_file_cache_and_defaults_to_false(string $cast): void
    {
        $this->assertRejects(eval('return '.var_export(new $cast('Y-m-d', strict: true), true).';'), 'tomorrow');

        $restored = $cast::__set_state(['outputFormat' => 'Y-m-d', 'inputFormat' => null, 'timezone' => null]);

        $this->assertInstanceOf(DateTimeInterface::class, $restored->get('tomorrow'));
    }

    /** @param  class-string<DateTimeCast|DateTimeImmutableCast>  $cast */
    #[DataProvider('dateCasts')]
    public function test_date_cast_messages_cap_the_rejected_value(string $cast): void
    {
        $value = str_repeat('x', 5000);
        $shown = str_repeat('x', 100).'…';

        $this->assertRejects(new $cast, $value, "Cannot parse \"{$shown}\" as a date.");
        $this->assertRejects(new $cast('Y-m-d', 'd/m/Y'), $value, "Cannot parse \"{$shown}\" using format \"d/m/Y\".");
    }

    private function assertRejects(CastsValue $cast, string $value, ?string $message = null): void
    {
        try {
            $cast->get($value);
        } catch (InvalidArgumentException $e) {
            $this->assertSame($message ?? $e->getMessage(), $e->getMessage());

            return;
        }

        $this->fail("Expected '{$value}' to be rejected.");
    }
}
