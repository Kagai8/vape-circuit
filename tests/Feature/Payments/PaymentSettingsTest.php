<?php

namespace Tests\Feature\Payments;

use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaystackGateway;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.provider' => 'fake',
            'payments.paystack.secret_key' => null,
            'payments.paystack.public_key' => null,
        ]);
    }

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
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

    public function test_admin_settings_expose_payment_configuration_with_fake_defaults(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->where('settings.payment_provider', 'fake')
                ->where('settings.paystack_public_key', '')
                ->where('payments.provider', 'fake')
                ->where('payments.configured', true)
                ->where('payments.providers.0.value', 'fake')
                ->where('payments.providers.0.label', 'Fake gateway (local & test)')
                ->where('payments.providers.1.value', 'paystack')
                ->where('payments.providers.1.label', 'Paystack')
                ->where('payments.paystack.configured', false)
                ->where('payments.paystack.mode', 'unknown')
                ->where('payments.paystack.public_key', '')
                ->where('payments.paystack.public_key_set', false)
                ->where('payments.paystack.secret_key_set', false)
                ->where('payments.paystack.secret_key_hint', null)
                ->where('payments.paystack.secret_source', null)
                ->where('payments.paystack.public_source', null)
                ->where('payments.fake_checkout_enabled', true)
                ->where('payments.webhook_url', route('payments.webhook', ['provider' => 'paystack'])));
    }

    public function test_admin_can_store_paystack_keys_encrypted_and_switch_provider(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'paystack',
                'paystack_public_key' => 'pk_test_1234567890',
                'paystack_secret_key' => 'sk_test_1234567890',
            ]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Settings saved.');

        $stored = Setting::query()->where('key', 'payments.paystack.secret_key')->firstOrFail();
        $this->assertIsArray($stored->value);
        $this->assertArrayHasKey('encrypted', $stored->value);
        $this->assertNotSame('sk_test_1234567890', $stored->value['encrypted']);
        $this->assertStringNotContainsString('sk_test_1234567890', json_encode($stored->value));

        $settings = app(StoreSettings::class);
        $this->assertSame('paystack', $settings->paymentProvider());
        $this->assertSame('sk_test_1234567890', $settings->paystackSecretKey());
        $this->assertSame('pk_test_1234567890', $settings->paystackPublicKey());

        $status = $settings->paystackStatus();
        $this->assertTrue($status['configured']);
        $this->assertSame('test', $status['mode']);
        $this->assertSame('pk_test_1234567890', $status['public_key']);
        $this->assertTrue($status['public_key_set']);
        $this->assertTrue($status['secret_key_set']);
        $this->assertSame('••••7890', $status['secret_key_hint']);
        $this->assertSame('settings', $status['secret_source']);
        $this->assertSame('settings', $status['public_source']);

        $this->assertInstanceOf(PaystackGateway::class, app(PaymentGatewayManager::class)->current());

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertDontSee('sk_test_1234567890')
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.payment_provider', 'paystack')
                ->where('settings.paystack_public_key', 'pk_test_1234567890')
                ->where('payments.provider', 'paystack')
                ->where('payments.configured', true)
                ->where('payments.paystack.configured', true)
                ->where('payments.paystack.mode', 'test')
                ->where('payments.paystack.public_key_set', true)
                ->where('payments.paystack.secret_key_set', true)
                ->where('payments.paystack.secret_key_hint', '••••7890')
                ->where('payments.paystack.secret_source', 'settings')
                ->where('payments.paystack.public_source', 'settings'));
    }

    public function test_switching_to_paystack_requires_a_secret_key(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'paystack',
                'paystack_public_key' => 'pk_test_1234567890',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'payment_provider' => 'Add a Paystack secret key before switching the payment provider to Paystack.',
            ]);

        $this->assertDatabaseCount('settings', 0);
        $this->assertSame('fake', app(StoreSettings::class)->paymentProvider());
    }

    public function test_blank_secret_keeps_the_saved_secret_and_remove_flag_clears_it(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'paystack',
                'paystack_public_key' => 'pk_test_1234567890',
                'paystack_secret_key' => 'sk_test_1234567890',
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'paystack',
                'paystack_public_key' => 'pk_test_9876543210',
                'paystack_secret_key' => '',
                'remove_paystack_secret' => false,
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(StoreSettings::class);
        $this->assertSame('sk_test_1234567890', $settings->paystackSecretKey());
        $this->assertSame('pk_test_9876543210', $settings->paystackPublicKey());

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'paystack',
                'paystack_public_key' => 'pk_test_9876543210',
                'remove_paystack_secret' => true,
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'payment_provider' => 'Paystack needs a secret key. Add a new secret key or switch the payment provider first.',
            ]);

        $this->assertSame('sk_test_1234567890', app(StoreSettings::class)->paystackSecretKey());

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'fake',
                'paystack_public_key' => '',
                'remove_paystack_secret' => true,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Settings saved.');

        $settings = app(StoreSettings::class);
        $this->assertSame('fake', $settings->paymentProvider());
        $this->assertNull($settings->paystackSecretKey());
        $this->assertNull($settings->paystackPublicKey());
        $this->assertFalse($settings->hasStoredSecret('payments.paystack.secret_key'));
        $this->assertFalse($settings->paystackStatus()['configured']);
    }

    public function test_paystack_keys_and_provider_are_validated(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'paystack',
                'paystack_public_key' => 'wrong_public_key',
                'paystack_secret_key' => 'wrong_secret_key',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'paystack_public_key' => 'The Paystack public key should start with pk_test_ or pk_live_.',
                'paystack_secret_key' => 'The Paystack secret key should start with sk_test_ or sk_live_.',
            ]);

        $this->assertDatabaseCount('settings', 0);

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'stripe',
                'paystack_public_key' => '',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors('payment_provider');

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_env_fallback_keys_are_reported_and_stored_keys_take_precedence(): void
    {
        $admin = $this->admin();

        config([
            'payments.provider' => 'paystack',
            'payments.paystack.secret_key' => 'sk_test_envsecret5678',
            'payments.paystack.public_key' => 'pk_test_envpublic1234',
        ]);

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.payment_provider', 'paystack')
                ->where('settings.paystack_public_key', 'pk_test_envpublic1234')
                ->where('payments.provider', 'paystack')
                ->where('payments.configured', true)
                ->where('payments.paystack.configured', true)
                ->where('payments.paystack.mode', 'test')
                ->where('payments.paystack.secret_key_hint', '••••5678')
                ->where('payments.paystack.secret_source', 'env')
                ->where('payments.paystack.public_source', 'env'));

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'payment_provider' => 'paystack',
                'paystack_public_key' => 'pk_live_storedpublic',
                'paystack_secret_key' => 'sk_live_storedsecret',
            ]))
            ->assertSessionHasNoErrors();

        $status = app(StoreSettings::class)->paystackStatus();
        $this->assertSame('live', $status['mode']);
        $this->assertSame('••••cret', $status['secret_key_hint']);
        $this->assertSame('settings', $status['secret_source']);
        $this->assertSame('settings', $status['public_source']);
        $this->assertSame('sk_live_storedsecret', app(StoreSettings::class)->paystackSecretKey());
        $this->assertSame('pk_live_storedpublic', app(StoreSettings::class)->paystackPublicKey());
    }
}
