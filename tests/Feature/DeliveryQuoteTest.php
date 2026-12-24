<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Delivery\DeliveryQuoteException;
use App\Services\Delivery\DeliveryQuoteRequest;
use App\Services\Delivery\DeliveryQuoteService;
use App\Services\Delivery\FlatRateDeliveryQuoteProvider;
use App\Services\Delivery\UberDirectDeliveryQuoteProvider;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeliveryQuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
    }

    private function address(): DeliveryQuoteRequest
    {
        return new DeliveryQuoteRequest(
            line1: '12 Waiyaki Way',
            line2: 'Apt 4B',
            area: 'Westlands',
            city: 'Nairobi',
            postalCode: '00100',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function uberConfig(): array
    {
        return array_merge((array) config('delivery.uber_direct'), [
            'environment' => 'sandbox',
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'customer_id' => 'test-customer-id',
            'scope' => 'eats.deliveries',
            'api_base' => 'https://sandbox-api.uber.com',
            'auth_base' => 'https://sandbox-login.uber.com',
            'timeout' => 5,
            'connect_timeout' => 3,
            'token_expiry_buffer_seconds' => 300,
            'quote_ttl_minutes' => 15,
        ]);
    }

    private function useUberDirect(): void
    {
        config(['delivery.uber_direct' => $this->uberConfig()]);
        app(StoreSettings::class)->set('delivery.provider', 'uber_direct');
    }

    private function fakeUberHappyPath(int $expiresIn = 2592000): void
    {
        Http::fake([
            'https://sandbox-login.uber.com/oauth/v2/token' => Http::response([
                'access_token' => 'uber-access-token',
                'token_type' => 'Bearer',
                'expires_in' => $expiresIn,
                'scope' => 'eats.deliveries',
            ], 200),
            'https://sandbox-api.uber.com/v1/customers/test-customer-id/delivery_quotes' => Http::response([
                'id' => 'quote_abc123',
                'fee' => 42500,
                'currency' => 'kes',
                'dropoff_eta' => now()->addMinutes(40)->toIso8601String(),
                'expires_at' => now()->startOfSecond()->addMinutes(12)->toIso8601String(),
            ], 200),
        ]);
    }

    public function test_flat_rate_provider_returns_a_local_estimate_by_default(): void
    {
        $this->travelTo(now()->startOfMinute());

        $service = app(DeliveryQuoteService::class);
        $this->assertSame('flat_rate', $service->providerIdentifier());
        $this->assertInstanceOf(FlatRateDeliveryQuoteProvider::class, $service->provider());

        $quote = $service->quote($this->address());

        $this->assertSame('flat_rate', $quote->provider);
        $this->assertSame('Local flat-rate estimate', $quote->providerLabel);
        $this->assertStringStartsWith('flat_', $quote->quoteId);
        $this->assertSame(300.0, $quote->fee);
        $this->assertSame('KES 300', $quote->feeLabel());
        $this->assertSame('KES', $quote->currency);
        $this->assertSame(30, $quote->etaMinMinutes);
        $this->assertSame(60, $quote->etaMaxMinutes);
        $this->assertSame('30–60 min', $quote->etaLabel());
        $this->assertTrue($quote->expiresAt->equalTo(now()->addMinutes(15)));
        Http::assertNothingSent();
    }

    public function test_flat_rate_provider_uses_admin_saved_settings(): void
    {
        $settings = app(StoreSettings::class);
        $settings->setMany([
            'delivery.flat_rate.fee' => 450,
            'delivery.flat_rate.eta_min' => 20,
            'delivery.flat_rate.eta_max' => 55,
        ]);

        $quote = app(DeliveryQuoteService::class)->quote($this->address());

        $this->assertSame(450.0, $quote->fee);
        $this->assertSame(20, $quote->etaMinMinutes);
        $this->assertSame(55, $quote->etaMaxMinutes);
        $this->assertSame('20–55 min', $quote->etaLabel());
    }

    public function test_uber_direct_provider_returns_a_live_quote_and_sends_structured_addresses(): void
    {
        $this->useUberDirect();
        $this->fakeUberHappyPath();

        $service = app(DeliveryQuoteService::class);
        $this->assertSame('uber_direct', $service->providerIdentifier());
        $this->assertInstanceOf(UberDirectDeliveryQuoteProvider::class, $service->provider());

        $quote = $service->quote($this->address());

        $this->assertSame('uber_direct', $quote->provider);
        $this->assertSame('Uber Direct live quote', $quote->providerLabel);
        $this->assertSame('quote_abc123', $quote->quoteId);
        $this->assertSame(425.0, $quote->fee);
        $this->assertSame('KES', $quote->currency);
        $this->assertSame(30, $quote->etaMinMinutes);
        $this->assertSame(40, $quote->etaMaxMinutes);
        $this->assertSame('30–40 min', $quote->etaLabel());
        $this->assertTrue($quote->expiresAt->equalTo(now()->startOfSecond()->addMinutes(12)));
        $this->assertTrue($quote->expiresAt->isFuture());

        Http::assertSent(function ($request): bool {
            if (! str_starts_with($request->url(), 'https://sandbox-login.uber.com/oauth/v2/token')) {
                return true;
            }

            $data = $request->data();

            return $data['client_id'] === 'test-client-id'
                && $data['client_secret'] === 'test-client-secret'
                && $data['grant_type'] === 'client_credentials'
                && $data['scope'] === 'eats.deliveries';
        });

        Http::assertSent(function ($request): bool {
            if ($request->url() !== 'https://sandbox-api.uber.com/v1/customers/test-customer-id/delivery_quotes') {
                return false;
            }

            $dropoff = json_decode((string) $request->data()['dropoff_address'], true);
            $pickup = json_decode((string) $request->data()['pickup_address'], true);

            return $request->hasHeader('Authorization', 'Bearer uber-access-token')
                && $dropoff['street_address'] === ['12 Waiyaki Way', 'Apt 4B']
                && $dropoff['state'] === 'Westlands'
                && $dropoff['city'] === 'Nairobi'
                && $dropoff['zip_code'] === '00100'
                && $dropoff['country'] === 'KE'
                && $pickup['city'] === 'Nairobi'
                && $pickup['country'] === 'KE';
        });
    }

    public function test_uber_direct_oauth_token_is_cached_across_quotes(): void
    {
        $this->useUberDirect();
        $this->fakeUberHappyPath();

        $service = app(DeliveryQuoteService::class);
        $service->quote($this->address());
        $service->quote($this->address());

        $tokenRequests = 0;
        $quoteRequests = 0;

        Http::assertSent(function ($request) use (&$tokenRequests, &$quoteRequests): bool {
            if (str_contains($request->url(), '/oauth/v2/token')) {
                $tokenRequests++;
            } elseif (str_contains($request->url(), '/delivery_quotes')) {
                $quoteRequests++;
            }

            return true;
        });

        $this->assertSame(1, $tokenRequests);
        $this->assertSame(2, $quoteRequests);
    }

    public function test_uber_direct_token_is_refreshed_after_it_expires(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->useUberDirect();
        $this->fakeUberHappyPath(expiresIn: 400);

        $service = app(DeliveryQuoteService::class);
        $service->quote($this->address());

        // Cached TTL is 400 - 300 buffer = 100 seconds.
        $this->travel(50)->seconds();
        $service->quote($this->address());

        $tokenRequestsBefore = 0;
        Http::assertSent(function ($request) use (&$tokenRequestsBefore): bool {
            if (str_contains($request->url(), '/oauth/v2/token')) {
                $tokenRequestsBefore++;
            }

            return true;
        });
        $this->assertSame(1, $tokenRequestsBefore);

        $this->travel(60)->seconds();
        $service->quote($this->address());

        $tokenRequestsAfter = 0;
        Http::assertSent(function ($request) use (&$tokenRequestsAfter): bool {
            if (str_contains($request->url(), '/oauth/v2/token')) {
                $tokenRequestsAfter++;
            }

            return true;
        });
        $this->assertSame(2, $tokenRequestsAfter);
    }

    public function test_uber_direct_falls_back_when_credentials_are_missing(): void
    {
        config(['delivery.uber_direct' => array_merge($this->uberConfig(), [
            'client_id' => null,
            'client_secret' => null,
            'customer_id' => null,
        ])]);
        app(StoreSettings::class)->set('delivery.provider', 'uber_direct');

        try {
            app(DeliveryQuoteService::class)->quote($this->address());
            $this->fail('Expected a DeliveryQuoteException.');
        } catch (DeliveryQuoteException $exception) {
            $this->assertSame(DeliveryQuoteException::UNAVAILABLE_MESSAGE, $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_uber_direct_throws_a_friendly_error_when_the_token_endpoint_fails(): void
    {
        $this->useUberDirect();
        Http::fake([
            'https://sandbox-login.uber.com/oauth/v2/token' => Http::response(['error' => 'invalid_client'], 401),
        ]);

        $this->expectException(DeliveryQuoteException::class);
        $this->expectExceptionMessage(DeliveryQuoteException::UNAVAILABLE_MESSAGE);

        try {
            app(DeliveryQuoteService::class)->quote($this->address());
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_uber_direct_throws_a_friendly_error_when_the_quote_endpoint_fails(): void
    {
        $this->useUberDirect();
        Http::fake([
            'https://sandbox-login.uber.com/oauth/v2/token' => Http::response([
                'access_token' => 'uber-access-token',
                'expires_in' => 2592000,
            ]),
            'https://sandbox-api.uber.com/v1/customers/test-customer-id/delivery_quotes' => Http::response([
                'message' => 'No couriers available',
            ], 422),
        ]);

        try {
            app(DeliveryQuoteService::class)->quote($this->address());
            $this->fail('Expected a DeliveryQuoteException.');
        } catch (DeliveryQuoteException $exception) {
            $this->assertSame(DeliveryQuoteException::UNAVAILABLE_MESSAGE, $exception->getMessage());
        }

        Http::assertSentCount(2);
    }

    public function test_uber_direct_throws_a_friendly_error_on_timeout_or_connection_failure(): void
    {
        $this->useUberDirect();
        Http::fake([
            'https://sandbox-login.uber.com/oauth/v2/token' => function (): never {
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
        ]);

        try {
            app(DeliveryQuoteService::class)->quote($this->address());
            $this->fail('Expected a DeliveryQuoteException.');
        } catch (DeliveryQuoteException $exception) {
            $this->assertSame(DeliveryQuoteException::UNAVAILABLE_MESSAGE, $exception->getMessage());
        }
    }

    public function test_uber_direct_throws_a_friendly_error_on_unexpected_payloads(): void
    {
        $this->useUberDirect();
        Http::fake([
            'https://sandbox-login.uber.com/oauth/v2/token' => Http::response([
                'access_token' => 'uber-access-token',
                'expires_in' => 2592000,
            ]),
            'https://sandbox-api.uber.com/v1/customers/test-customer-id/delivery_quotes' => Http::response([
                'id' => 'quote_without_fee',
            ], 200),
        ]);

        try {
            app(DeliveryQuoteService::class)->quote($this->address());
            $this->fail('Expected a DeliveryQuoteException.');
        } catch (DeliveryQuoteException $exception) {
            $this->assertSame(DeliveryQuoteException::UNAVAILABLE_MESSAGE, $exception->getMessage());
        }
    }

    public function test_uber_direct_retries_once_with_a_fresh_token_on_unauthorized(): void
    {
        $this->useUberDirect();

        $tokenCalls = 0;
        $quoteCalls = 0;

        Http::fake(function ($request) use (&$tokenCalls, &$quoteCalls) {
            if (str_contains($request->url(), '/oauth/v2/token')) {
                $tokenCalls++;

                return Http::response([
                    'access_token' => 'token-'.$tokenCalls,
                    'expires_in' => 2592000,
                ]);
            }

            $quoteCalls++;

            if ($quoteCalls === 1) {
                return Http::response(['message' => 'Token expired'], 401);
            }

            return Http::response([
                'id' => 'quote_retry',
                'fee' => 35000,
                'currency' => 'KES',
                'duration' => 1800,
                'expires_at' => now()->addMinutes(10)->toIso8601String(),
            ]);
        });

        $quote = app(DeliveryQuoteService::class)->quote($this->address());

        $this->assertSame('quote_retry', $quote->quoteId);
        $this->assertSame(350.0, $quote->fee);
        $this->assertSame(2, $tokenCalls);
        $this->assertSame(2, $quoteCalls);
        $this->assertSame(24, $quote->etaMinMinutes);
        $this->assertSame(36, $quote->etaMaxMinutes);
    }

    public function test_uber_direct_quote_expiry_falls_back_to_the_configured_ttl_when_missing_or_past(): void
    {
        $this->travelTo(now()->startOfMinute());
        $this->useUberDirect();

        Http::fake([
            'https://sandbox-login.uber.com/oauth/v2/token' => Http::response([
                'access_token' => 'uber-access-token',
                'expires_in' => 2592000,
            ]),
            'https://sandbox-api.uber.com/v1/customers/test-customer-id/delivery_quotes' => Http::response([
                'id' => 'quote_no_expiry',
                'fee' => 42000,
                'currency' => 'KES',
                'expires_at' => now()->subMinute()->toIso8601String(),
            ]),
        ]);

        $quote = app(DeliveryQuoteService::class)->quote($this->address());

        $this->assertTrue($quote->expiresAt->equalTo(now()->addMinutes(15)));
    }

    public function test_provider_can_be_switched_from_admin_settings_without_code_changes(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->where('settings.delivery_provider', 'flat_rate')
                ->where('settings.flat_rate_fee', 300)
                ->where('settings.flat_rate_per_km', 50)
                ->where('settings.own_driver_per_km', 50)
                ->where('settings.pickup_building', '')
                ->where('settings.pickup_area', '')
                ->where('settings.flat_rate_eta_min', 30)
                ->where('settings.flat_rate_eta_max', 60)
                ->where('uber.configured', false));

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'delivery_provider' => 'uber_direct',
                'flat_rate_fee' => 350,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Settings saved.');

        $this->assertSame('uber_direct', app(StoreSettings::class)->get('delivery.provider'));

        $service = app(DeliveryQuoteService::class);
        $this->assertSame('uber_direct', $service->providerIdentifier());

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'delivery_provider' => 'flat_rate',
                'flat_rate_fee' => 350,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Settings saved.');

        $service = app(DeliveryQuoteService::class);
        $this->assertSame('flat_rate', $service->providerIdentifier());

        $quote = $service->quote($this->address());
        $this->assertSame(350.0, $quote->fee);
    }

    public function test_flat_rate_provider_adds_a_distance_charge_when_coordinates_are_known(): void
    {
        $handled = app(DeliveryQuoteService::class)->quote(new DeliveryQuoteRequest(
            line1: '12 Waiyaki Way',
            area: 'Westlands',
            city: 'Nairobi',
            postalCode: '00100',
            latitude: -1.2570,
            longitude: 36.8065,
        ));

        $this->assertSame(355.6, $handled->fee);
        $this->assertNotNull($handled->distanceKm);
        $this->assertSame(1.1, round($handled->distanceKm, 1));
        $this->assertSame(1.1, $handled->toArray()['distance_km']);

        $withoutCoordinates = app(DeliveryQuoteService::class)->quote($this->address());
        $this->assertSame(300.0, $withoutCoordinates->fee);
        $this->assertNull($withoutCoordinates->distanceKm);
        $this->assertNull($withoutCoordinates->toArray()['distance_km']);
    }

    public function test_own_driver_provider_adds_the_distance_charge_and_respects_per_km_settings(): void
    {
        $settings = app(StoreSettings::class);
        $settings->setMany([
            'delivery.provider' => 'own_driver',
            'delivery.own_driver.fee' => 250,
            'delivery.own_driver.per_km' => 40,
        ]);

        $quote = app(DeliveryQuoteService::class)->quote(new DeliveryQuoteRequest(
            line1: '12 Waiyaki Way',
            area: 'Westlands',
            city: 'Nairobi',
            latitude: -1.2570,
            longitude: 36.8065,
        ));

        $this->assertSame('own_driver', $quote->provider);
        $this->assertSame(294.48, $quote->fee);
        $this->assertSame(1.1, $quote->toArray()['distance_km']);
    }

    public function test_pickup_formatted_address_does_not_repeat_area_already_in_address(): void
    {
        app(StoreSettings::class)->setMany([
            'pickup.building' => 'Bihi Towers',
            'pickup.address' => 'Westlands Road, Westlands',
            'pickup.area' => 'Westlands',
            'pickup.city' => 'Nairobi',
        ]);

        $this->assertSame(
            'Bihi Towers, Westlands Road, Westlands, Nairobi',
            app(StoreSettings::class)->pickupFormattedAddress(),
        );
    }

    public function test_admin_can_save_pickup_building_area_coordinates_and_distance_rates(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'flat_rate_per_km' => 65,
                'own_driver_fee' => 250,
                'own_driver_per_km' => 40,
                'own_driver_eta_min' => 20,
                'own_driver_eta_max' => 45,
                'pickup_building' => 'Bihi Towers',
                'pickup_address' => 'Moi Avenue',
                'pickup_area' => 'Westlands',
                'pickup_latitude' => -1.267,
                'pickup_longitude' => 36.8065,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Settings saved.');

        $settings = app(StoreSettings::class);
        $delivery = $settings->delivery();
        $pickup = $settings->pickup();

        $this->assertSame(65, $delivery['flat_rate_per_km']);
        $this->assertSame(40, $delivery['own_driver_per_km']);
        $this->assertSame('Bihi Towers', $pickup['building']);
        $this->assertSame('Westlands', $pickup['area']);
        $this->assertSame('Bihi Towers, Moi Avenue, Westlands, Nairobi', $settings->pickupFormattedAddress());
        $this->assertSame(-1.267, $settings->pickupLatitude());
        $this->assertSame(36.8065, $settings->pickupLongitude());

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->where('settings.flat_rate_per_km', 65)
                ->where('settings.own_driver_per_km', 40)
                ->where('settings.pickup_building', 'Bihi Towers')
                ->where('settings.pickup_area', 'Westlands')
                ->where('settings.pickup_latitude', -1.267)
                ->where('settings.pickup_longitude', 36.8065));
    }

    public function test_admin_settings_validate_distance_rates_and_pickup_building_area(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'flat_rate_per_km' => -1,
                'own_driver_per_km' => 'fast',
                'pickup_building' => '',
                'pickup_area' => '',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'flat_rate_per_km',
                'own_driver_per_km',
                'pickup_building',
                'pickup_area',
            ]);

        $this->assertDatabaseCount('settings', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settingsPayload(array $overrides = []): array
    {
        return array_merge([
            'delivery_provider' => 'flat_rate',
            'flat_rate_fee' => 300,
            'flat_rate_eta_min' => 30,
            'flat_rate_eta_max' => 60,
            'pickup_name' => 'Vape Circuit Store',
            'pickup_phone' => '+254711223344',
            'pickup_address' => 'Westlands Road, Westlands',
            'pickup_city' => 'Nairobi',
            'contact_email' => 'orders@vapecircuit.co.ke',
            'contact_location' => 'Westlands, Nairobi',
            'contact_hours' => 'Mon–Sat · 9am–6pm',
            'contact_whatsapp' => '+254799887766',
        ], $overrides);
    }

    public function test_admin_settings_can_be_saved_and_are_reflected_on_the_storefront(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = app(StoreSettings::class);
        $this->assertSame([
            'provider' => 'flat_rate',
            'flat_rate_fee' => 300,
            'flat_rate_per_km' => 50,
            'flat_rate_eta_min' => 30,
            'flat_rate_eta_max' => 60,
            'own_driver_fee' => 300,
            'own_driver_per_km' => 50,
            'own_driver_eta_min' => 20,
            'own_driver_eta_max' => 45,
        ], $settings->delivery());
        $this->assertSame([
            'name' => 'Vape Circuit Store',
            'phone' => '+254711223344',
            'building' => '',
            'address' => 'Westlands Road, Westlands',
            'area' => '',
            'city' => 'Nairobi',
        ], $settings->pickup());
        $this->assertSame('orders@vapecircuit.co.ke', $settings->contact()['email']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('storefront.contact.email', 'orders@vapecircuit.co.ke')
            ->where('storefront.contact.whatsapp', '+254799887766')
            ->where('storefront.contact.location', 'Westlands, Nairobi'));

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->where('settings.pickup_name', 'Vape Circuit Store')
                ->where('settings.pickup_phone', '+254711223344')
                ->where('settings.contact_email', 'orders@vapecircuit.co.ke')
                ->where('settings.contact_whatsapp', '+254799887766'));
    }

    public function test_own_driver_provider_uses_admin_saved_fee_and_eta(): void
    {
        $settings = app(StoreSettings::class);
        $settings->setMany([
            'delivery.provider' => 'own_driver',
            'delivery.own_driver.fee' => 250,
            'delivery.own_driver.eta_min' => 15,
            'delivery.own_driver.eta_max' => 35,
        ]);

        $service = app(DeliveryQuoteService::class);
        $this->assertSame('own_driver', $service->providerIdentifier());
        $this->assertSame('Own delivery riders', $service->providerLabel());

        $quote = $service->quote($this->address());

        $this->assertSame('own_driver', $quote->provider);
        $this->assertSame('Own delivery riders', $quote->providerLabel);
        $this->assertStringStartsWith('own_', $quote->quoteId);
        $this->assertSame(250.0, $quote->fee);
        $this->assertSame('KES 250', $quote->feeLabel());
        $this->assertSame('KES', $quote->currency);
        $this->assertSame(15, $quote->etaMinMinutes);
        $this->assertSame(35, $quote->etaMaxMinutes);
        $this->assertSame('15–35 min', $quote->etaLabel());
        $this->assertTrue($quote->expiresAt->isFuture());
        Http::assertNothingSent();
    }

    public function test_pickup_quote_is_free_and_ready_for_collection(): void
    {
        $this->travelTo(now()->startOfSecond());

        $quote = app(DeliveryQuoteService::class)->pickupQuote();

        $this->assertSame('pickup', $quote->provider);
        $this->assertSame('Pickup from store', $quote->providerLabel);
        $this->assertStringStartsWith('pickup_', $quote->quoteId);
        $this->assertSame(0.0, $quote->fee);
        $this->assertSame('KES 0', $quote->feeLabel());
        $this->assertSame('KES', $quote->currency);
        $this->assertSame(0, $quote->etaMinMinutes);
        $this->assertSame(0, $quote->etaMaxMinutes);
        $this->assertSame('Ready for collection', $quote->etaLabel());
        $this->assertTrue($quote->expiresAt->equalTo(now()->addMinutes(30)));
    }

    public function test_admin_settings_validate_input(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'delivery_provider' => 'drone',
                'flat_rate_fee' => -10,
                'flat_rate_eta_min' => 90,
                'flat_rate_eta_max' => 30,
                'contact_email' => 'not-an-email',
                'pickup_address' => '',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'delivery_provider',
                'flat_rate_fee',
                'flat_rate_eta_max',
                'contact_email',
                'pickup_address',
            ]);

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_only_admins_can_manage_settings(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->get('/admin/settings')->assertRedirect('/login');

        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
        $this->actingAs($staff)->put('/admin/settings', $this->settingsPayload())->assertForbidden();

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_uber_direct_status_reports_configured_credentials(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        config(['delivery.uber_direct' => $this->uberConfig()]);

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertInertia(fn (Assert $page) => $page
                ->where('uber.provider', 'sandbox')
                ->where('uber.configured', true)
                ->where('uber.environment', 'sandbox'));
    }
}
