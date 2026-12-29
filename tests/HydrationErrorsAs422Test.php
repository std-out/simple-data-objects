<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Support\Facades\Route;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Tests\Fixtures\InjectableOrderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\InjectableRouteOrderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\InjectableUserData;
use StdOut\SimpleDataObjects\Tests\Laravel\TestCase;

class HydrationErrorsAs422Test extends TestCase
{
    private const string MESSAGE = 'Input could not be processed.';

    protected function setUp(): void
    {
        parent::setUp();

        Route::post('/order', static fn (InjectableOrderData $data): array => $data->toArray());
        Route::post('/route-order', static fn (InjectableRouteOrderData $data): array => $data->toArray());
        Route::post('/user', static fn (InjectableUserData $data): array => $data->toArray());
        Route::post('/form', static fn (InjectableOrderData $data): array => $data->toArray())->middleware('web');
    }

    public function test_a_hydration_failure_is_a_500_by_default(): void
    {
        $response = $this->postJson('/order', ['id' => 'abc', 'status' => 'active'])->assertStatus(500);

        $this->assertInstanceOf(DataHydrationException::class, $response->exception);
    }

    public function test_every_failed_field_is_listed_without_its_value(): void
    {
        config(['simple-data-objects.hydration_errors_as_422' => true]);

        $response = $this->postJson('/order', [
            'id' => 'bad-id',
            'status' => 'bad-status',
            'pin' => 'bad-pin',
            'owner' => ['name' => 'Bob'],
        ])->assertStatus(422);

        $this->assertSame([
            'id' => [self::MESSAGE],
            'status' => [self::MESSAGE],
            'pin' => [self::MESSAGE],
            'owner.email' => [self::MESSAGE],
        ], $response->json('errors'));
        $this->assertStringNotContainsString('bad-', (string) $response->getContent());
        $this->assertStringNotContainsString('SimpleDataObjects', (string) $response->getContent());
    }

    public function test_a_form_request_is_redirected_back_with_the_errors(): void
    {
        config(['simple-data-objects.hydration_errors_as_422' => true, 'app.key' => str_repeat('k', 32)]);

        $this->post('/form', ['id' => 'abc', 'status' => 'active'])
            ->assertRedirect()
            ->assertSessionHasErrors(['id' => self::MESSAGE]);
    }

    public function test_an_error_in_a_data_class_stays_a_500(): void
    {
        config(['simple-data-objects.hydration_errors_as_422' => true]);

        $response = $this->postJson('/order', ['id' => 1, 'status' => 'active', 'misconfigured' => ['a']])->assertStatus(500);

        $this->assertStringContainsString('variadic constructor parameters cannot be hydrated', (string) $response->exception?->getMessage());
    }

    public function test_a_failure_the_request_input_does_not_explain_stays_a_500(): void
    {
        config(['simple-data-objects.hydration_errors_as_422' => true]);

        $response = $this->postJson('/route-order', ['id' => 1, 'status' => 'active'])->assertStatus(500);

        $this->assertSame(
            "Invalid value for field 'id': Cannot convert string to int without loss.",
            $response->exception?->getMessage(),
        );
    }

    public function test_validation_errors_and_valid_input_are_unaffected(): void
    {
        config(['simple-data-objects.hydration_errors_as_422' => true]);

        $invalid = $this->postJson('/user', ['name' => 'Alice', 'email' => 'nope'])->assertStatus(422);

        $this->assertSame(['email'], array_keys($invalid->json('errors')));
        $this->assertNotSame([self::MESSAGE], $invalid->json('errors.email'));
        $this->postJson('/order', ['id' => 1, 'status' => 'active'])
            ->assertOk()
            ->assertJsonPath('id', 1);
    }
}
