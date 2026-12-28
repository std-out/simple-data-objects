<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Casts\BooleanCast;
use StdOut\SimpleDataObjects\Casts\CommaSeparatedCast;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;
use StdOut\SimpleDataObjects\Casts\EnumCast;
use StdOut\SimpleDataObjects\Casts\FloatCast;
use StdOut\SimpleDataObjects\Casts\IntegerCast;
use StdOut\SimpleDataObjects\Casts\JsonCast;
use StdOut\SimpleDataObjects\Casts\TrimCast;
use StdOut\SimpleDataObjects\Casts\UuidCast;
use StdOut\SimpleDataObjects\Contracts\CastsValue;
use StdOut\SimpleDataObjects\Tests\Fixtures\EmptyKeyProvider;
use StdOut\SimpleDataObjects\Tests\Fixtures\FilterData;
use StdOut\SimpleDataObjects\Tests\Fixtures\OrderWithUuidData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Priority;
use StdOut\SimpleDataObjects\Tests\Fixtures\ProductData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SecretData;
use StdOut\SimpleDataObjects\Tests\Fixtures\StaticKeyProvider;
use StdOut\SimpleDataObjects\Tests\Fixtures\Status;

class PrimitiveCastsTest extends TestCase
{
    // IntegerCast

    public function test_integer_cast_converts_string_to_int(): void
    {
        $this->assertSame(42, (new IntegerCast)->get('42'));
    }

    public function test_integer_cast_converts_an_integral_float_to_int(): void
    {
        $this->assertSame(12, (new IntegerCast)->get(12.0));
    }

    /** @return iterable<string, array{CastsValue, mixed}> */
    public static function valuesACastCannotConvertWithoutLoss(): iterable
    {
        yield 'IntegerCast, word' => [new IntegerCast, 'abc'];
        yield 'IntegerCast, overflowing string' => [new IntegerCast, '99999999999999999999'];
        yield 'IntegerCast, overflowing float' => [new IntegerCast, 1e20];
        yield 'IntegerCast, fraction' => [new IntegerCast, 12.9];
        yield 'IntegerCast, bool' => [new IntegerCast, true];
        yield 'FloatCast, word' => [new FloatCast, 'abc'];
        yield 'FloatCast, decimal comma' => [new FloatCast, '1,5'];
        yield 'FloatCast, bool' => [new FloatCast, true];
        yield 'BooleanCast, unknown word' => [new BooleanCast, 'maybe'];
        yield 'BooleanCast, two' => [new BooleanCast, 2];
        yield 'BooleanCast, minus one' => [new BooleanCast, -1];
    }

    #[DataProvider('valuesACastCannotConvertWithoutLoss')]
    public function test_a_cast_rejects_a_value_it_cannot_convert_without_loss(CastsValue $cast, mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $cast->get($value);
    }

    public function test_casts_accept_the_documented_values(): void
    {
        $this->assertSame([-7, 3], [(new IntegerCast)->get('-7'), (new IntegerCast)->get(3)]);
        $this->assertSame([1.5, 2.0, 1.0e3], [(new FloatCast)->get('1.5'), (new FloatCast)->get(2), (new FloatCast)->get('1e3')]);
        $this->assertSame([true, false, false, false], [(new BooleanCast)->get(1), (new BooleanCast)->get(0), (new BooleanCast)->get(''), (new BooleanCast)->get('NO')]);
    }

    public function test_integer_cast_null_returns_null(): void
    {
        $this->assertNull((new IntegerCast)->get(null));
        $this->assertNull((new IntegerCast)->set(null));
    }

    public function test_integer_cast_hydrates_via_dto(): void
    {
        $product = ProductData::from(['sku' => 'abc', 'quantity' => '5', 'price' => '9.99', 'available' => '1', 'meta' => '{}']);

        $this->assertSame(5, $product->quantity);
        $this->assertIsInt($product->quantity);
    }

    // FloatCast

    public function test_float_cast_converts_string_to_float(): void
    {
        $this->assertSame(12.99, (new FloatCast)->get('12.99'));
    }

    public function test_float_cast_rounds_to_decimals(): void
    {
        $this->assertSame(12.99, (new FloatCast(2))->get('12.9876'));
    }

    public function test_float_cast_null_returns_null(): void
    {
        $this->assertNull((new FloatCast)->get(null));
    }

    public function test_float_cast_hydrates_via_dto(): void
    {
        $product = ProductData::from(['sku' => 'abc', 'quantity' => '5', 'price' => '9.9876', 'available' => '1', 'meta' => '{}']);

        $this->assertSame(9.99, $product->price);
    }

    // BooleanCast

    public function test_boolean_cast_truthy_strings(): void
    {
        $cast = new BooleanCast;

        $this->assertTrue($cast->get('true'));
        $this->assertTrue($cast->get('1'));
        $this->assertTrue($cast->get('yes'));
        $this->assertTrue($cast->get('on'));
        $this->assertTrue($cast->get('TRUE'));
    }

    public function test_boolean_cast_falsy_strings(): void
    {
        $cast = new BooleanCast;

        $this->assertFalse($cast->get('false'));
        $this->assertFalse($cast->get('0'));
        $this->assertFalse($cast->get('no'));
        $this->assertFalse($cast->get('off'));
    }

    public function test_boolean_cast_passes_through_bool(): void
    {
        $cast = new BooleanCast;

        $this->assertTrue($cast->get(true));
        $this->assertFalse($cast->get(false));
    }

    public function test_boolean_cast_null_returns_null(): void
    {
        $this->assertNull((new BooleanCast)->get(null));
    }

    public function test_boolean_cast_hydrates_via_dto(): void
    {
        $product = ProductData::from(['sku' => 'abc', 'quantity' => '5', 'price' => '9.99', 'available' => 'yes', 'meta' => '{}']);

        $this->assertTrue($product->available);
    }

    // TrimCast

    public function test_trim_cast_removes_whitespace(): void
    {
        $this->assertSame('hello', (new TrimCast)->get('  hello  '));
    }

    public function test_trim_cast_lowercase(): void
    {
        $this->assertSame('hello world', (new TrimCast(TrimCast::LOWERCASE))->get('  Hello World  '));
    }

    public function test_trim_cast_uppercase(): void
    {
        $this->assertSame('HELLO WORLD', (new TrimCast(TrimCast::UPPERCASE))->get('  hello world  '));
    }

    public function test_trim_cast_changes_the_case_of_non_ascii_text(): void
    {
        $this->assertSame('іван@example.com', (new TrimCast(TrimCast::LOWERCASE))->get(' ІВАН@Example.COM '));
        $this->assertSame('ЇЖАК@EXAMPLE.COM', (new TrimCast(TrimCast::UPPERCASE))->get(' їжак@Example.com '));
        $this->assertSame('іван', (new TrimCast(TrimCast::LOWERCASE))->set('ІВАН'));
        $this->assertSame('ІВАН', (new TrimCast)->get(' ІВАН '));
    }

    public function test_trim_cast_null_returns_null(): void
    {
        $this->assertNull((new TrimCast)->get(null));
    }

    public function test_trim_cast_serializes_trimmed(): void
    {
        $product = ProductData::from(['sku' => '  ABC-123  ', 'quantity' => '5', 'price' => '9.99', 'available' => '1', 'meta' => '{}']);

        $this->assertSame('abc-123', $product->sku);
        $this->assertSame('abc-123', $product->toArray()['sku']);
    }

    // JsonCast

    public function test_json_cast_decodes_string_to_array(): void
    {
        $result = (new JsonCast)->get('{"key":"value"}');

        $this->assertSame(['key' => 'value'], $result);
    }

    public function test_json_cast_encodes_array_to_string(): void
    {
        $result = (new JsonCast)->set(['key' => 'value']);

        $this->assertSame('{"key":"value"}', $result);
    }

    public function test_json_cast_passes_through_array(): void
    {
        $array = ['key' => 'value'];

        $this->assertSame($array, (new JsonCast)->get($array));
    }

    public function test_json_cast_null_returns_null(): void
    {
        $this->assertNull((new JsonCast)->get(null));
        $this->assertNull((new JsonCast)->set(null));
    }

    public function test_json_cast_invalid_json_throws(): void
    {
        $this->expectException(JsonException::class);

        (new JsonCast)->get('not-json');
    }

    public function test_json_cast_hydrates_and_serializes_via_dto(): void
    {
        $product = ProductData::from(['sku' => 'abc', 'quantity' => '5', 'price' => '9.99', 'available' => '1', 'meta' => '{"color":"red"}']);

        $this->assertSame(['color' => 'red'], $product->meta);
        $this->assertSame('{"color":"red"}', $product->toArray()['meta']);
    }

    // EncryptedCast — XSalsa20-Poly1305 via libsodium (authenticated AEAD)

    public function test_encrypted_cast_round_trip(): void
    {
        $cast = new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI=');
        $encrypted = $cast->set('secret-token');

        $this->assertNotNull($encrypted);
        $this->assertNotSame('secret-token', $encrypted);
        $this->assertSame('secret-token', $cast->get($encrypted));
    }

    public function test_encrypted_cast_produces_different_output_each_time(): void
    {
        $cast = new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI=');

        $this->assertNotSame($cast->set('value'), $cast->set('value'));
    }

    public function test_encrypted_cast_null_returns_null(): void
    {
        $cast = new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI=');

        $this->assertNull($cast->get(null));
        $this->assertNull($cast->set(null));
    }

    public function test_encrypted_cast_invalid_base64_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI='))->get('not!!valid!!base64!!####');
    }

    public function test_encrypted_cast_too_short_value_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('too short');

        // 10 bytes < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES (24)
        $short = sodium_bin2base64(str_repeat('x', 10), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        (new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI='))->get($short);
    }

    public function test_encrypted_cast_tampered_ciphertext_throws(): void
    {
        $cast = new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI=');
        $encrypted = $cast->set('secret');

        $decoded = sodium_base642bin($encrypted, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $tampered = substr($decoded, 0, -1).chr(ord(substr($decoded, -1)) ^ 0xFF);
        $tamperedB64 = sodium_bin2base64($tampered, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        $this->expectException(\RuntimeException::class);
        $cast->get($tamperedB64);
    }

    public function test_encrypted_cast_different_keys_cannot_decrypt(): void
    {
        $encrypted = (new EncryptedCast('t5ML2Usu0021nOgH3jcP+ouX/XNgMKXCj+2fb83M0nE='))->set('secret');

        $this->expectException(\RuntimeException::class);
        (new EncryptedCast('gmK4pRlco+xTd/fXU7T42nSxTsVYVebTpo4zmOF8zXw='))->get($encrypted);
    }

    public function test_encrypted_cast_output_is_url_safe_base64(): void
    {
        $encrypted = (new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI='))->set('hello');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $encrypted);
    }

    public function test_encrypted_cast_hydrates_and_decrypts_via_dto(): void
    {
        $cast = new EncryptedCast('TU/pBcXXXWPceeZh0Zt76EgWHOl78yIlUaMoRPQZeME=');
        $encrypted = $cast->set('my-api-token');

        $secret = SecretData::from(['token' => $encrypted]);

        $this->assertSame('my-api-token', $secret->token);
    }

    public function test_encrypted_cast_serializes_on_to_array(): void
    {
        $secret = SecretData::from(['token' => (new EncryptedCast('TU/pBcXXXWPceeZh0Zt76EgWHOl78yIlUaMoRPQZeME='))->set('my-api-token')]);
        $array = $secret->toArray();

        $this->assertNotSame('my-api-token', $array['token']);
        $this->assertSame('my-api-token', (new EncryptedCast('TU/pBcXXXWPceeZh0Zt76EgWHOl78yIlUaMoRPQZeME='))->get($array['token']));
    }

    public function test_encrypted_cast_resolves_key_from_environment(): void
    {
        $_ENV['SDO_TEST_ENC_KEY'] = '6iygaMx2UEIC9V32O3i43921RDiiBnAsJiPRgossE1Y=';

        try {
            $encrypted = (new EncryptedCast(env: 'SDO_TEST_ENC_KEY'))->set('secret');

            // Same key material as passing the literal key directly
            $this->assertSame('secret', (new EncryptedCast('6iygaMx2UEIC9V32O3i43921RDiiBnAsJiPRgossE1Y='))->get($encrypted));
        } finally {
            unset($_ENV['SDO_TEST_ENC_KEY']);
        }
    }

    public function test_encrypted_cast_missing_env_variable_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Environment variable 'SDO_TEST_MISSING_KEY'");

        new EncryptedCast(env: 'SDO_TEST_MISSING_KEY');
    }

    public function test_encrypted_cast_requires_exactly_one_key_source(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EncryptedCast;
    }

    public function test_encrypted_cast_rejects_more_than_one_key_source(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Provide exactly one of $key, $env or $provider.');

        new EncryptedCast('XniGPtH/ufxmsdYWNLEmv46yAmfnmWKX7uubGcjA9zI=', provider: StaticKeyProvider::class);
    }

    public function test_encrypted_cast_resolves_key_from_provider(): void
    {
        $encrypted = (new EncryptedCast(provider: StaticKeyProvider::class))->set('secret');

        $this->assertSame('secret', (new EncryptedCast('s/rAunJu2UVFegODXBdxxfC+RlDT66KL7yeKID87Hrw='))->get($encrypted));
    }

    public function test_encrypted_cast_rejects_a_class_that_is_not_a_key_provider(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Key provider 'stdClass' must implement");

        new EncryptedCast(provider: \stdClass::class);
    }

    public function test_encrypted_cast_rejects_an_empty_key_from_provider(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('returned an empty key');

        new EncryptedCast(provider: EmptyKeyProvider::class);
    }

    public function test_encrypted_cast_hides_the_derived_key_from_every_dump(): void
    {
        $cast = new EncryptedCast('adwDDehVBoyyh48+JHnjn6/uCnnVprN2E9+X0oaMrSw=');
        $key = sodium_crypto_generichash('adwDDehVBoyyh48+JHnjn6/uCnnVprN2E9+X0oaMrSw=', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        $dumps = [var_export($cast, true), print_r((array) $cast, true), (string) json_encode((array) $cast), print_r($cast, true)];

        foreach ($dumps as $dump) {
            $this->assertStringNotContainsString($key, $dump);
            $this->assertStringNotContainsString(bin2hex($key), $dump);
        }
    }

    public function test_encrypted_cast_rejects_both_key_and_env(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EncryptedCast(key: 'a', env: 'B');
    }

    // EnumCast::set() missing paths

    public function test_enum_cast_set_returns_null_for_null(): void
    {
        $cast = new EnumCast(Status::class, Status::Inactive);

        $this->assertNull($cast->set(null));
    }

    public function test_enum_cast_set_returns_name_for_pure_unit_enum(): void
    {
        $cast = new EnumCast(Priority::class);

        $this->assertSame('High', $cast->set(Priority::High));
    }

    public function test_enum_cast_set_passes_through_non_enum_value(): void
    {
        $cast = new EnumCast(Status::class);

        $this->assertSame('raw_value', $cast->set('raw_value'));
    }

    public function test_enum_cast_get_returns_default_for_pure_unit_enum_string_value(): void
    {
        $cast = new EnumCast(Priority::class, Priority::Low);

        $this->assertSame(Priority::Low, $cast->get('anything'));
    }

    public function test_boolean_cast_set_returns_null_for_null(): void
    {
        $this->assertNull((new BooleanCast)->set(null));
    }

    public function test_float_cast_set_delegates_to_get(): void
    {
        $cast = new FloatCast(2);

        $this->assertSame(3.14, $cast->set(3.14159));
    }

    // UuidCast

    public function test_uuid_cast_accepts_valid_uuid(): void
    {
        $this->assertSame(
            '9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab',
            (new UuidCast)->get('9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab'),
        );
    }

    public function test_uuid_cast_normalizes_case_to_lowercase(): void
    {
        $this->assertSame(
            '9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab',
            (new UuidCast)->get('9D3B1F6E-2C4A-4B8E-9F0A-1234567890AB'),
        );
    }

    public function test_uuid_cast_rejects_invalid_format(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UuidCast)->get('not-a-uuid');
    }

    public function test_uuid_cast_get_returns_null_for_null(): void
    {
        $this->assertNull((new UuidCast)->get(null));
    }

    public function test_uuid_cast_set_delegates_to_get(): void
    {
        $this->assertSame(
            '9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab',
            (new UuidCast)->set('9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab'),
        );
        $this->assertNull((new UuidCast)->set(null));
    }

    public function test_uuid_cast_hydrates_and_serializes_via_dto(): void
    {
        $order = OrderWithUuidData::from(['id' => '9D3B1F6E-2C4A-4B8E-9F0A-1234567890AB']);

        $this->assertSame('9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab', $order->id);
        $this->assertSame('9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab', $order->toArray()['id']);
    }

    public function test_uuid_cast_set_state_restores_instance(): void
    {
        $cast = UuidCast::__set_state([]);

        $this->assertInstanceOf(UuidCast::class, $cast);
        $this->assertSame(
            '9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab',
            $cast->get('9d3b1f6e-2c4a-4b8e-9f0a-1234567890ab'),
        );
    }

    // CommaSeparatedCast

    public function test_comma_separated_cast_splits_and_trims_by_default(): void
    {
        $this->assertSame(['a', 'b', 'c'], (new CommaSeparatedCast)->get('a, b, c'));
    }

    public function test_comma_separated_cast_passes_through_array(): void
    {
        $array = ['a', 'b'];

        $this->assertSame($array, (new CommaSeparatedCast)->get($array));
    }

    public function test_comma_separated_cast_empty_string_returns_empty_array(): void
    {
        $this->assertSame([], (new CommaSeparatedCast)->get(''));
    }

    public function test_comma_separated_cast_custom_separator_without_trim(): void
    {
        $cast = new CommaSeparatedCast(separator: '|', trim: false);

        $this->assertSame([' a ', ' b '], $cast->get(' a | b '));
    }

    public function test_comma_separated_cast_get_returns_null_for_null(): void
    {
        $this->assertNull((new CommaSeparatedCast)->get(null));
    }

    public function test_comma_separated_cast_set_joins_array_back_with_separator(): void
    {
        $this->assertSame('a,b,c', (new CommaSeparatedCast)->set(['a', 'b', 'c']));
    }

    public function test_comma_separated_cast_set_returns_null_for_null(): void
    {
        $this->assertNull((new CommaSeparatedCast)->set(null));
    }

    public function test_comma_separated_cast_set_state_restores_instance(): void
    {
        $cast = CommaSeparatedCast::__set_state(['separator' => '|', 'trim' => false]);

        $this->assertSame([' a ', ' b '], $cast->get(' a | b '));
        $this->assertSame(' a | b ', $cast->set([' a ', ' b ']));
    }

    public function test_comma_separated_cast_hydrates_and_serializes_via_dto(): void
    {
        $filter = FilterData::from(['tags' => 'a, b, c', 'raw' => ' x | y ']);

        $this->assertSame(['a', 'b', 'c'], $filter->tags);
        $this->assertSame([' x ', ' y '], $filter->raw);

        $array = $filter->toArray();

        $this->assertSame('a,b,c', $array['tags']);
        $this->assertSame(' x | y ', $array['raw']);
    }

    public function test_encrypted_cast_refuses_to_encrypt_an_array(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('got array');

        (new EncryptedCast(key: 'Yq+HBHZPr46oL8Yc6cTDkItsuX1GOmNOnlh9fIhdsO8='))->set(['pan' => '4111111111111111']);
    }

    public function test_encrypted_cast_encrypts_stringable_values(): void
    {
        $cast = new EncryptedCast(key: 'Yq+HBHZPr46oL8Yc6cTDkItsuX1GOmNOnlh9fIhdsO8=');
        $value = new class implements \Stringable
        {
            public function __toString(): string
            {
                return 'secret';
            }
        };

        $this->assertSame('secret', $cast->get($cast->set($value)));
    }

    public function test_comma_separated_cast_max_items_limits_strings_and_arrays(): void
    {
        $cast = new CommaSeparatedCast(maxItems: 3);

        $this->assertSame(['a', 'b', 'c'], $cast->get('a, b ,c'));
        $this->assertSame(['a', 'b', 'c'], $cast->get(['a', 'b', 'c']));

        foreach (['a,b,c,d', ['a', 'b', 'c', 'd']] as $tooMany) {
            try {
                $cast->get($tooMany);
                $this->fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('CommaSeparatedCast accepts at most 3 items.', $e->getMessage());
            }
        }
    }

    public function test_comma_separated_cast_max_items_survives_export(): void
    {
        $cast = eval('return '.var_export(new CommaSeparatedCast('|', false, 1), true).';');

        $this->assertSame([' a '], $cast->get(' a '));
        $this->expectException(InvalidArgumentException::class);
        $cast->get('a|b');
    }

    public function test_comma_separated_cast_rejects_a_non_positive_max_items(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('$maxItems must be at least 1');

        new CommaSeparatedCast(maxItems: 0);
    }

    public function test_float_cast_accepts_non_finite_values_when_finite_is_false(): void
    {
        $this->assertSame(INF, (new FloatCast(finite: false))->get(INF));
        $this->assertNan((new FloatCast(finite: false))->get(NAN));
    }

    public function test_float_cast_rejects_inf_and_nan_by_default(): void
    {
        $cast = new FloatCast;

        $this->assertSame(1.5, $cast->get('1.5'));
        $this->assertNull($cast->get(null));

        foreach ([INF, -INF, NAN, '1e400'] as $value) {
            try {
                $cast->get($value);
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('FloatCast rejects INF and NAN; pass finite: false to accept them.', $e->getMessage());
            }
        }
    }

    public function test_float_cast_set_state_keeps_finite_and_defaults_it_for_old_caches(): void
    {
        $this->assertEquals(new FloatCast(2, false), FloatCast::__set_state(['decimals' => 2, 'finite' => false]));
        $this->assertEquals(new FloatCast(2), FloatCast::__set_state(['decimals' => 2]));
    }

    public function test_enum_cast_reads_back_the_case_name_it_writes_for_a_pure_enum(): void
    {
        $cast = new EnumCast(Priority::class, Priority::Low);

        $this->assertSame(Priority::High, $cast->get($cast->set(Priority::High)));
        $this->assertSame(Priority::Low, $cast->get('Urgent'));
        $this->assertSame(Priority::Low, $cast->get(1));
    }

    public function test_uuid_cast_rejects_a_trailing_newline(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UuidCast)->get("9D3B1F6E-2C4A-4B8E-9F0A-1234567890AB\n");
    }

    /** @return iterable<string, array{CommaSeparatedCast, array<mixed>}> */
    public static function itemsThatWouldSplit(): iterable
    {
        yield 'separator inside' => [new CommaSeparatedCast, ['a,b', 'c']];
        yield 'only the separator' => [new CommaSeparatedCast, [',']];
        yield 'keyed items' => [new CommaSeparatedCast, ['x' => 'a', 'y' => 'b,c']];
        yield 'separator formed at the border' => [new CommaSeparatedCast('||'), ['a|', 'b']];
    }

    /** @param  array<mixed>  $items */
    #[DataProvider('itemsThatWouldSplit')]
    public function test_comma_separated_set_rejects_items_it_could_not_read_back(CommaSeparatedCast $cast, array $items): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CommaSeparatedCast cannot write an item that contains the separator \'');

        $cast->set($items);
    }

    public function test_comma_separated_set_writes_other_items_as_before(): void
    {
        $this->assertSame('', new CommaSeparatedCast()->set([]));
        $this->assertSame('a|b,1,1.5', new CommaSeparatedCast()->set(['x' => 'a|b', 'y' => 1, 'z' => 1.5]));
        $this->assertSame('a,b||c', new CommaSeparatedCast('||')->set(['a,b', 'c']));
    }
}
