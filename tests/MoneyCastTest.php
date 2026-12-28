<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RoundingMode;
use StdOut\SimpleDataObjects\Casts\MoneyCast;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\ExactMoneyData;
use StdOut\SimpleDataObjects\Tests\Fixtures\OrderWithMoneyData;
use StdOut\SimpleDataObjects\ValueObjects\Money;

class MoneyCastTest extends TestCase
{
    // Money value object

    public function test_money_stores_amount_and_currency(): void
    {
        $money = new Money(1099, 'USD');

        $this->assertSame(1099, $money->amount);
        $this->assertSame('USD', $money->currency);
    }

    public function test_money_to_decimal_defaults_to_two_places(): void
    {
        $this->assertSame('10.99', (new Money(1099, 'USD'))->toDecimal());
    }

    public function test_money_to_decimal_accepts_custom_decimals(): void
    {
        $this->assertSame('1099', (new Money(1099, 'JPY'))->toDecimal(0));
        $this->assertSame('1.099', (new Money(1099, 'BHD'))->toDecimal(3));
    }

    public function test_to_decimal_is_exact_beyond_float_precision(): void
    {
        $this->assertSame('92233720368547758.07', (new Money(PHP_INT_MAX, 'USD'))->toDecimal());
        $this->assertSame('-92233720368547758.08', (new Money(PHP_INT_MIN, 'USD'))->toDecimal());
        $this->assertSame('90071992547409.93', (new Money(9007199254740993, 'USD'))->toDecimal());
    }

    public function test_to_decimal_pads_small_and_negative_amounts(): void
    {
        $this->assertSame('0.00', (new Money(0, 'USD'))->toDecimal());
        $this->assertSame('-0.05', (new Money(-5, 'USD'))->toDecimal());
        $this->assertSame('0.005', (new Money(5, 'BHD'))->toDecimal(3));
        $this->assertSame('-12.34', (new Money(-1234, 'USD'))->toDecimal());
        $this->assertSame('100', (new Money(1, 'X'))->toDecimal(-2));
        $this->assertSame('0', (new Money(0, 'X'))->toDecimal(-2));
        $this->assertSame('900719925474099300', (new Money(9007199254740993, 'X'))->toDecimal(-2));
    }

    public function test_money_equals(): void
    {
        $this->assertTrue((new Money(1099, 'USD'))->equals(new Money(1099, 'USD')));
        $this->assertFalse((new Money(1099, 'USD'))->equals(new Money(1099, 'EUR')));
        $this->assertFalse((new Money(1099, 'USD'))->equals(new Money(500, 'USD')));
    }

    public function test_money_add(): void
    {
        $result = (new Money(1099, 'USD'))->add(new Money(1, 'USD'));

        $this->assertSame(1100, $result->amount);
        $this->assertSame('USD', $result->currency);
    }

    public function test_money_add_rejects_mismatched_currency(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money(1099, 'USD'))->add(new Money(1, 'EUR'));
    }

    public function test_money_subtract(): void
    {
        $result = (new Money(1099, 'USD'))->subtract(new Money(99, 'USD'));

        $this->assertSame(1000, $result->amount);
    }

    public function test_money_subtract_rejects_mismatched_currency(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money(1099, 'USD'))->subtract(new Money(1, 'EUR'));
    }

    public function test_money_to_string(): void
    {
        $this->assertSame('10.99 USD', (string) new Money(1099, 'USD'));
    }

    // MoneyCast::get()

    public function test_get_accepts_int_minor_units(): void
    {
        $money = (new MoneyCast('USD'))->get(1099);

        $this->assertSame(1099, $money->amount);
        $this->assertSame('USD', $money->currency);
    }

    public function test_get_accepts_decimal_string(): void
    {
        $money = (new MoneyCast('USD'))->get('10.99');

        $this->assertSame(1099, $money->amount);
    }

    public function test_get_accepts_array_with_matching_currency(): void
    {
        $money = (new MoneyCast('USD'))->get(['amount' => 1099, 'currency' => 'USD']);

        $this->assertSame(1099, $money->amount);
        $this->assertSame('USD', $money->currency);
    }

    public function test_get_array_without_currency_defaults_to_configured(): void
    {
        $money = (new MoneyCast('USD'))->get(['amount' => 1099]);

        $this->assertSame('USD', $money->currency);
    }

    public function test_get_array_with_mismatched_currency_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new MoneyCast('USD'))->get(['amount' => 1099, 'currency' => 'EUR']);
    }

    public function test_get_passes_through_matching_money_instance(): void
    {
        $input = new Money(1099, 'USD');

        $this->assertSame($input, (new MoneyCast('USD'))->get($input));
    }

    public function test_get_rejects_mismatched_money_instance(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new MoneyCast('USD'))->get(new Money(1099, 'EUR'));
    }

    public function test_get_returns_null_for_null(): void
    {
        $this->assertNull((new MoneyCast('USD'))->get(null));
    }

    public function test_get_rejects_non_numeric_string(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new MoneyCast('USD'))->get('not-a-number');
    }

    public function test_get_rejects_unsupported_type(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new MoneyCast('USD'))->get(10.99);
    }

    public function test_get_respects_custom_decimals(): void
    {
        $money = (new MoneyCast('JPY', decimals: 0))->get('1099');

        $this->assertSame(1099, $money->amount);
    }

    public function test_get_rounds_half_up_deterministically_without_float_drift(): void
    {
        // Binary float can't represent 1.005 or 2.005 exactly. A float-based
        // parser gives inconsistent results for these two equally-exact
        // half-cent amounts (100 vs 201); string-based parsing must not.
        $this->assertSame(101, (new MoneyCast('USD'))->get('1.005')->amount);
        $this->assertSame(201, (new MoneyCast('USD'))->get('2.005')->amount);
    }

    public function test_get_rounds_extra_fraction_digits(): void
    {
        $this->assertSame(2000, (new MoneyCast('USD'))->get('19.999')->amount);
        $this->assertSame(1999, (new MoneyCast('USD'))->get('19.994')->amount);
    }

    public function test_get_pads_short_fraction_with_zeros(): void
    {
        $this->assertSame(1090, (new MoneyCast('USD'))->get('10.9')->amount);
        $this->assertSame(1000, (new MoneyCast('USD'))->get('10')->amount);
    }

    public function test_get_accepts_leading_dot_decimal_string(): void
    {
        $this->assertSame(99, (new MoneyCast('USD'))->get('.99')->amount);
    }

    public function test_get_accepts_negative_decimal_string(): void
    {
        $this->assertSame(-1099, (new MoneyCast('USD'))->get('-10.99')->amount);
    }

    public function test_get_accepts_explicit_plus_sign(): void
    {
        $this->assertSame(1099, (new MoneyCast('USD'))->get('+10.99')->amount);
    }

    public function test_get_rejects_scientific_notation(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new MoneyCast('USD'))->get('1e3');
    }

    public function test_get_handles_large_amounts_without_precision_loss(): void
    {
        $this->assertSame(10000000099, (new MoneyCast('USD'))->get('100000000.99')->amount);
    }

    // MoneyCast::set()

    public function test_set_serializes_to_int_minor_units(): void
    {
        $this->assertSame(1099, (new MoneyCast('USD'))->set(new Money(1099, 'USD')));
    }

    public function test_set_returns_null_for_null(): void
    {
        $this->assertNull((new MoneyCast('USD'))->set(null));
    }

    public function test_set_rejects_mismatched_currency(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new MoneyCast('USD'))->set(new Money(1099, 'EUR'));
    }

    // __set_state

    public function test_set_state_restores_instance(): void
    {
        $cast = MoneyCast::__set_state(['currency' => 'USD', 'decimals' => 2]);

        $this->assertSame(1099, $cast->get('10.99')->amount);
    }

    // Hydration / serialization via DTO

    public function test_hydrates_and_serializes_via_dto(): void
    {
        $order = OrderWithMoneyData::from(['price' => '10.99']);

        $this->assertInstanceOf(Money::class, $order->price);
        $this->assertSame(1099, $order->price->amount);
        $this->assertSame('USD', $order->price->currency);
        $this->assertSame(1099, $order->toArray()['price']);
    }

    public function test_cast_accepts_the_largest_representable_amount(): void
    {
        $this->assertSame(PHP_INT_MAX, (new MoneyCast('USD'))->get('92233720368547758.07')->amount);
        $this->assertSame(-PHP_INT_MAX, (new MoneyCast('USD'))->get('-92233720368547758.07')->amount);
    }

    public function test_cast_rejects_amounts_beyond_the_integer_range_instead_of_saturating(): void
    {
        foreach (['92233720368547758.08', '99999999999999999999.00', str_repeat('9', 400), '92233720368547758.075'] as $amount) {
            try {
                (new MoneyCast('USD'))->get($amount);
                $this->fail("Expected {$amount} to be rejected.");
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Decimal amount exceeds the supported range of minor units.', $e->getMessage());
            }
        }
    }

    public function test_reject_mode_accepts_only_exact_amounts(): void
    {
        $cast = new MoneyCast('USD', rounding: null);

        foreach (['1.50' => 150, '1.500' => 150, '-1.500' => -150, '1.5' => 150, '1' => 100, '1.' => 100, '.5' => 50, '92233720368547758.0700' => PHP_INT_MAX] as $amount => $minorUnits) {
            $this->assertSame($minorUnits, $cast->get((string) $amount)?->amount);
        }

        $this->assertSame(1005, $cast->get(1005)?->amount);

        foreach (['1.005', '-1.005', '1.5001', '0.001', '92233720368547758.071'] as $amount) {
            foreach ([$amount, ['amount' => $amount]] as $value) {
                try {
                    $cast->get($value);
                    $this->fail("Expected {$amount} to be rejected.");
                } catch (InvalidArgumentException $e) {
                    $this->assertSame('Decimal amount has more than 2 fraction digits.', $e->getMessage());
                }
            }
        }

        $this->assertSame(5, new MoneyCast('JPY', 0, null)->get('5.0')?->amount);
    }

    /** @return iterable<string, array{RoundingMode, list<int>}> */
    public static function roundingModes(): iterable
    {
        yield 'HalfAwayFromZero' => [RoundingMode::HalfAwayFromZero, [100, 101, 102, 101, -101, -102, -101]];
        yield 'HalfTowardsZero' => [RoundingMode::HalfTowardsZero, [100, 100, 101, 101, -100, -101, -101]];
        yield 'HalfEven' => [RoundingMode::HalfEven, [100, 100, 102, 101, -100, -102, -101]];
        yield 'HalfOdd' => [RoundingMode::HalfOdd, [100, 101, 101, 101, -101, -101, -101]];
        yield 'TowardsZero' => [RoundingMode::TowardsZero, [100, 100, 101, 100, -100, -101, -100]];
        yield 'AwayFromZero' => [RoundingMode::AwayFromZero, [101, 101, 102, 101, -101, -102, -101]];
        yield 'NegativeInfinity' => [RoundingMode::NegativeInfinity, [100, 100, 101, 100, -101, -102, -101]];
        yield 'PositiveInfinity' => [RoundingMode::PositiveInfinity, [101, 101, 102, 101, -100, -101, -100]];
    }

    /** @param  list<int>  $expected */
    #[DataProvider('roundingModes')]
    public function test_excess_digits_are_rounded_by_the_chosen_mode(RoundingMode $mode, array $expected): void
    {
        $cast = new MoneyCast('USD', rounding: $mode);
        $amounts = ['1.0049', '1.005', '1.015', '1.00501', '-1.005', '-1.015', '-1.00501'];

        $this->assertSame($expected, array_map(static fn (string $amount): ?int => $cast->get($amount)?->amount, $amounts));
        $this->assertSame(150, $cast->get('1.500')?->amount);
        $this->assertSame(PHP_INT_MAX, $cast->get('92233720368547758.070')?->amount);
    }

    public function test_the_largest_amount_is_rejected_only_when_it_is_rounded_up(): void
    {
        $this->assertSame(PHP_INT_MAX, new MoneyCast('USD', rounding: RoundingMode::TowardsZero)->get('92233720368547758.079')?->amount);
        $this->assertSame(-PHP_INT_MAX, new MoneyCast('USD', rounding: RoundingMode::PositiveInfinity)->get('-92233720368547758.079')?->amount);

        $this->expectExceptionMessage('Decimal amount exceeds the supported range of minor units.');

        new MoneyCast('USD', rounding: RoundingMode::NegativeInfinity)->get('-92233720368547758.071');
    }

    public function test_a_half_is_rounded_to_an_even_digit_when_there_are_no_kept_digits(): void
    {
        $cast = new MoneyCast('JPY', 0, RoundingMode::HalfEven);

        $this->assertSame([0, 2, 2], [$cast->get('.5')?->amount, $cast->get('1.5')?->amount, $cast->get('2.5')?->amount]);
    }

    public function test_set_state_reads_the_mode_and_defaults_to_the_one_of_older_caches(): void
    {
        $state = ['currency' => 'USD', 'decimals' => 2];

        $this->assertSame(101, MoneyCast::__set_state($state)->get('1.005')?->amount);
        $this->assertSame(100, MoneyCast::__set_state($state + ['rounding' => RoundingMode::HalfEven])->get('1.005')?->amount);

        $this->expectExceptionMessage('fraction digits');

        MoneyCast::__set_state($state + ['rounding' => null])->get('1.005');
    }

    public function test_the_mode_survives_the_metadata_cache_and_reports_a_field_error(): void
    {
        $dir = sys_get_temp_dir().'/sdo_money_'.bin2hex(random_bytes(6));

        try {
            foreach ([1, 2] as $_) {
                MetadataRegistry::flush();
                MetadataRegistry::setStoragePath($dir);

                $data = ExactMoneyData::from(['price' => '1.500', 'tax' => '1.005']);

                $this->assertSame([150, 100], [$data->price->amount, $data->tax?->amount]);
                $this->assertSame(
                    ['price' => "Invalid value for field 'price': Decimal amount has more than 2 fraction digits."],
                    ExactMoneyData::fromResult(['price' => '1.005'])->errors(),
                );
                $this->assertTrue(MetadataRegistry::isPersisted(ExactMoneyData::class));
            }
        } finally {
            MetadataRegistry::clearCache();
            MetadataRegistry::setStoragePath('');
            rmdir($dir);
        }
    }

    public function test_cast_rejects_long_non_numeric_input_in_linear_time(): void
    {
        $start = hrtime(true);

        try {
            (new MoneyCast('USD'))->get(str_repeat('1', 200_000).'x');
            $this->fail('Expected the amount to be rejected.');
        } catch (InvalidArgumentException) {
        }

        $this->assertLessThan(1_000_000_000, hrtime(true) - $start);
    }
}
