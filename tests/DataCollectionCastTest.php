<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Laravel\AsDataCollection;
use StdOut\SimpleDataObjects\Laravel\DataCollectionCast;
use StdOut\SimpleDataObjects\Tests\Fixtures\CastableAccountData;
use StdOut\SimpleDataObjects\Tests\Fixtures\CastableItemData;
use StdOut\SimpleDataObjects\Tests\Fixtures\CastableSecretData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ComparableValuesData;
use StdOut\SimpleDataObjects\Tests\Fixtures\HiddenEncryptedData;
use StdOut\SimpleDataObjects\Tests\Fixtures\LedgerEntryData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SealedEventData;
use StdOut\SimpleDataObjects\TypedDataCollection;

/**
 * Direct, isolated tests of the cast class itself — $model is unused by
 * get()/set()/compare(), so a mock with no expectations is enough. Real
 * wiring through an actual Eloquent model is covered by EloquentCastTest.
 */
class DataCollectionCastTest extends TestCase
{
    private function cast(): DataCollectionCast
    {
        return new DataCollectionCast(CastableItemData::class);
    }

    private function model(): Model
    {
        return $this->createMock(Model::class);
    }

    public function test_get_returns_null_for_null_value(): void
    {
        $this->assertNull($this->cast()->get($this->model(), 'items', null, []));
    }

    public function test_get_hydrates_from_json_string(): void
    {
        $items = $this->cast()->get($this->model(), 'items', '[{"sku":"ABC","quantity":2}]', []);

        $this->assertInstanceOf(TypedDataCollection::class, $items);
        $this->assertSame('ABC', $items[0]->sku);
    }

    public function test_get_hydrates_from_array(): void
    {
        $items = $this->cast()->get($this->model(), 'items', [['sku' => 'ABC', 'quantity' => 2]], []);

        $this->assertCount(1, $items);
    }

    public function test_get_throws_on_invalid_json(): void
    {
        $this->expectException(DataHydrationException::class);

        $this->cast()->get($this->model(), 'items', 'not-valid-json{', []);
    }

    public function test_set_returns_null_for_null_value(): void
    {
        $this->assertNull($this->cast()->set($this->model(), 'items', null, []));
    }

    public function test_set_serializes_a_hydrated_collection(): void
    {
        $json = $this->cast()->set($this->model(), 'items', CastableItemData::collection([
            ['sku' => 'ABC', 'quantity' => 2],
        ]), []);

        $this->assertJsonStringEqualsJsonString('[{"sku":"ABC","quantity":2}]', $json);
    }

    public function test_set_hydrates_a_plain_array_before_serializing(): void
    {
        $json = $this->cast()->set($this->model(), 'items', [['sku' => 'ABC', 'quantity' => 2]], []);

        $this->assertJsonStringEqualsJsonString('[{"sku":"ABC","quantity":2}]', $json);
    }

    public function test_compare_returns_true_for_identical_raw_values(): void
    {
        $raw = '[{"sku":"ABC","quantity":2}]';

        $this->assertTrue($this->cast()->compare($this->model(), 'items', $raw, $raw));
    }

    public function test_compare_returns_false_when_either_side_is_null(): void
    {
        $raw = '[{"sku":"ABC","quantity":2}]';

        $this->assertFalse($this->cast()->compare($this->model(), 'items', null, $raw));
        $this->assertFalse($this->cast()->compare($this->model(), 'items', $raw, null));
    }

    public function test_compare_decodes_before_comparing(): void
    {
        $orderedOneWay = '[{"sku":"ABC","quantity":2}]';
        $orderedTheOtherWay = '[{"quantity":2,"sku":"ABC"}]';

        $this->assertTrue($this->cast()->compare($this->model(), 'items', $orderedOneWay, $orderedTheOtherWay));
    }

    public function test_compare_detects_a_genuine_difference(): void
    {
        $a = '[{"sku":"ABC","quantity":2}]';
        $b = '[{"sku":"XYZ","quantity":9}]';

        $this->assertFalse($this->cast()->compare($this->model(), 'items', $a, $b));
    }

    public function test_as_data_collection_of_builds_the_cast_argument_string(): void
    {
        $this->assertSame(AsDataCollection::class.':'.CastableItemData::class, AsDataCollection::of(CastableItemData::class));
    }

    public function test_as_data_collection_cast_using_resolves_to_a_data_collection_cast_for_the_given_class(): void
    {
        $cast = AsDataCollection::castUsing([CastableItemData::class]);

        $this->assertInstanceOf(DataCollectionCast::class, $cast);
        $this->assertInstanceOf(TypedDataCollection::class, $cast->get($this->model(), 'items', [], []));
    }

    public function test_compare_matches_encrypted_fields_by_plaintext(): void
    {
        $cast = new DataCollectionCast(CastableSecretData::class);
        $raw = fn (string $pan): string => $cast->set($this->model(), 'secrets', [new CastableSecretData('visa', $pan)], []);

        $this->assertTrue($cast->compare($this->model(), 'secrets', $raw('4111111111111111'), $raw('4111111111111111')));
        $this->assertFalse($cast->compare($this->model(), 'secrets', $raw('4111111111111111'), $raw('4000000000000002')));
    }

    public function test_get_keeps_every_digit_of_a_big_integer(): void
    {
        $items = (new DataCollectionCast(LedgerEntryData::class))->get($this->model(), 'items', '[{"reference":12345678901234567890}]', []);

        $this->assertSame('12345678901234567890', $items[0]->reference);
    }

    public function test_compare_matches_equal_objects_held_without_a_cast(): void
    {
        $cast = new DataCollectionCast(ComparableValuesData::class);
        $items = static fn (string $date): array => [['value' => new \DateTimeImmutable($date)]];

        $this->assertTrue($cast->compare($this->model(), 'items', $items('2024-01-01'), $items('2024-01-01')));
        $this->assertFalse($cast->compare($this->model(), 'items', $items('2024-01-01'), $items('2024-01-02')));
    }

    public function test_compare_matches_equal_objects_next_to_an_encrypted_field(): void
    {
        $cast = new DataCollectionCast(SealedEventData::class);
        $items = static fn (string $date): array => [new SealedEventData('abc', new \DateTimeImmutable($date))];

        $this->assertTrue($cast->compare($this->model(), 'items', $items('2024-01-01'), $items('2024-01-01')));
        $this->assertFalse($cast->compare($this->model(), 'items', $items('2024-01-01'), $items('2024-01-02')));
    }

    public function test_a_context_stores_and_compares_hidden_fields(): void
    {
        $cast = AsDataCollection::castUsing([CastableAccountData::class, 'storage']);
        $items = static fn (string $token): array => [new CastableAccountData('alice', $token)];
        $stored = '[{"login":"alice","token":"secret"}]';

        $this->assertSame($stored, $cast->set($this->model(), 'accounts', $items('secret'), []));
        $this->assertSame('secret', $cast->get($this->model(), 'accounts', $stored, [])?->first()?->token);
        $this->assertTrue($cast->compare($this->model(), 'accounts', $items('secret'), $items('secret')));
        $this->assertFalse($cast->compare($this->model(), 'accounts', $items('secret'), $items('changed')));
    }

    public function test_without_a_context_hidden_fields_are_dropped_as_before(): void
    {
        $cast = AsDataCollection::castUsing([CastableAccountData::class]);

        $this->assertSame('[{"login":"alice"}]', $cast->set($this->model(), 'accounts', [new CastableAccountData('alice', 'secret')], []));
        $this->assertTrue($cast->compare($this->model(), 'accounts', [new CastableAccountData('alice', 'a')], [new CastableAccountData('alice', 'b')]));
    }

    public function test_as_data_collection_of_appends_the_context(): void
    {
        $this->assertSame(AsDataCollection::class.':'.CastableAccountData::class.',storage', AsDataCollection::of(CastableAccountData::class, 'storage'));
    }

    public function test_a_context_compares_encrypted_hidden_fields_by_plaintext(): void
    {
        $cast = new DataCollectionCast(HiddenEncryptedData::class, 'storage');
        $raw = fn (string $pan): string => (string) $cast->set($this->model(), 'cards', [new HiddenEncryptedData('visa', $pan)], []);

        $this->assertTrue($cast->compare($this->model(), 'cards', $raw('4111111111111111'), $raw('4111111111111111')));
        $this->assertFalse($cast->compare($this->model(), 'cards', $raw('4111111111111111'), $raw('4000000000000002')));
    }
}
