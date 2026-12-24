<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Laravel\DataObjectCast;
use StdOut\SimpleDataObjects\Tests\Fixtures\CastableAccountData;
use StdOut\SimpleDataObjects\Tests\Fixtures\CastableAddressData;
use StdOut\SimpleDataObjects\Tests\Fixtures\CastablePaymentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\CastableSecretData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ComparableValuesData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SealedEventData;
use StdOut\SimpleDataObjects\ValueObjects\Money;

/**
 * Direct, isolated tests of the cast class itself — $model is unused by
 * get()/set()/compare(), so a mock with no expectations is enough. Real
 * wiring through an actual Eloquent model is covered by EloquentCastTest.
 */
class DataObjectCastTest extends TestCase
{
    private function cast(): DataObjectCast
    {
        return new DataObjectCast(CastableAddressData::class);
    }

    private function model(): Model
    {
        return $this->createMock(Model::class);
    }

    public function test_get_returns_null_for_null_value(): void
    {
        $this->assertNull($this->cast()->get($this->model(), 'address', null, []));
    }

    public function test_get_hydrates_from_json_string(): void
    {
        $address = $this->cast()->get($this->model(), 'address', '{"street":"1 Main St","city":"Kyiv"}', []);

        $this->assertInstanceOf(CastableAddressData::class, $address);
        $this->assertSame('1 Main St', $address->street);
    }

    public function test_get_hydrates_from_array(): void
    {
        $address = $this->cast()->get($this->model(), 'address', ['street' => '1 Main St', 'city' => 'Kyiv'], []);

        $this->assertSame('Kyiv', $address->city);
    }

    public function test_set_returns_null_for_null_value(): void
    {
        $this->assertNull($this->cast()->set($this->model(), 'address', null, []));
    }

    public function test_set_serializes_an_instance_to_json(): void
    {
        $json = $this->cast()->set($this->model(), 'address', new CastableAddressData('1 Main St', 'Kyiv'), []);

        $this->assertJsonStringEqualsJsonString('{"street":"1 Main St","city":"Kyiv"}', $json);
    }

    public function test_set_hydrates_an_array_before_serializing(): void
    {
        $json = $this->cast()->set($this->model(), 'address', ['street' => '1 Main St', 'city' => 'Kyiv'], []);

        $this->assertJsonStringEqualsJsonString('{"street":"1 Main St","city":"Kyiv"}', $json);
    }

    public function test_compare_returns_true_for_identical_raw_values(): void
    {
        $raw = '{"street":"1 Main St","city":"Kyiv"}';

        $this->assertTrue($this->cast()->compare($this->model(), 'address', $raw, $raw));
    }

    public function test_compare_returns_false_when_either_side_is_null(): void
    {
        $raw = '{"street":"1 Main St","city":"Kyiv"}';

        $this->assertFalse($this->cast()->compare($this->model(), 'address', null, $raw));
        $this->assertFalse($this->cast()->compare($this->model(), 'address', $raw, null));
    }

    public function test_compare_decodes_before_comparing(): void
    {
        $orderedOneWay = '{"street":"1 Main St","city":"Kyiv"}';
        $orderedTheOtherWay = '{"city":"Kyiv","street":"1 Main St"}';

        $this->assertTrue($this->cast()->compare($this->model(), 'address', $orderedOneWay, $orderedTheOtherWay));
    }

    public function test_compare_detects_a_genuine_difference(): void
    {
        $a = '{"street":"1 Main St","city":"Kyiv"}';
        $b = '{"street":"2 Other St","city":"Lviv"}';

        $this->assertFalse($this->cast()->compare($this->model(), 'address', $a, $b));
    }

    public function test_set_drops_hidden_fields_without_a_context(): void
    {
        $json = (new DataObjectCast(CastableAccountData::class))->set($this->model(), 'account', new CastableAccountData('alice', 'secret'), []);

        $this->assertJsonStringEqualsJsonString('{"login":"alice"}', $json);
    }

    public function test_set_keeps_hidden_fields_visible_in_the_context(): void
    {
        $cast = CastableAccountData::castUsing(['storage']);

        $json = $cast->set($this->model(), 'account', new CastableAccountData('alice', 'secret'), []);

        $this->assertJsonStringEqualsJsonString('{"login":"alice","token":"secret"}', $json);
    }

    public function test_compare_with_a_context_detects_a_hidden_field_change(): void
    {
        $cast = CastableAccountData::castUsing(['storage']);

        $this->assertFalse($cast->compare($this->model(), 'account', '{"login":"alice","token":"a"}', '{"login":"alice","token":"b"}'));
        $this->assertTrue($cast->compare($this->model(), 'account', '{"login":"alice","token":"a"}', '{"token":"a","login":"alice"}'));
    }

    public function test_compare_rejects_instances_of_different_classes(): void
    {
        $cast = new DataObjectCast(CastablePaymentData::class);

        $this->assertFalse($cast->compare($this->model(), 'payment', '{"type":"card","last4":"4242"}', '{"type":"bank","iban":"UA00"}'));
    }

    public function test_compare_matches_encrypted_fields_by_plaintext(): void
    {
        $cast = new DataObjectCast(CastableSecretData::class);
        $raw = fn (string $pan): string => $cast->set($this->model(), 'secret', new CastableSecretData('visa', $pan), []);

        $this->assertTrue($cast->compare($this->model(), 'secret', $raw('4111111111111111'), $raw('4111111111111111')));
        $this->assertFalse($cast->compare($this->model(), 'secret', $raw('4111111111111111'), $raw('4000000000000002')));
    }

    public function test_compare_matches_equal_objects_held_without_a_cast(): void
    {
        $cast = new DataObjectCast(ComparableValuesData::class);
        $value = static fn (int $amount): array => ['value' => new Money($amount, 'UAH')];

        $this->assertTrue($cast->compare($this->model(), 'value', $value(100), $value(100)));
        $this->assertFalse($cast->compare($this->model(), 'value', $value(100), $value(200)));
    }

    public function test_compare_matches_equal_objects_next_to_an_encrypted_field(): void
    {
        $cast = new DataObjectCast(SealedEventData::class);
        $value = static fn (string $date): SealedEventData => new SealedEventData('abc', new \DateTimeImmutable($date));

        $this->assertTrue($cast->compare($this->model(), 'event', $value('2024-01-01'), $value('2024-01-01')));
        $this->assertFalse($cast->compare($this->model(), 'event', $value('2024-01-01'), $value('2024-01-02')));
    }
}
