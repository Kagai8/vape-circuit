<?php

namespace Tests\Feature\Sms;

use App\Models\Setting;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SmsSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sms.provider' => 'africastalking',
            'sms.africastalking.username' => 'sandbox',
            'sms.africastalking.api_key' => null,
            'sms.africastalking.environment' => 'sandbox',
            'sms.africastalking.sender_id' => null,
            'sms.notifications.order_placed' => true,
            'sms.notifications.order_status' => true,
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
            'sms_provider' => 'africastalking',
            'sms_environment' => 'sandbox',
            'sms_username' => 'sandbox',
            'sms_sender_id' => '',
            'sms_api_key' => '',
            'remove_sms_api_key' => false,
            'sms_notify_order_placed' => true,
            'sms_notify_order_status' => true,
        ], $overrides);
    }

    public function test_admin_settings_expose_sms_configuration_defaults(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->where('settings.sms_provider', 'africastalking')
                ->where('settings.sms_environment', 'sandbox')
                ->where('settings.sms_username', 'sandbox')
                ->where('settings.sms_sender_id', '')
                ->where('settings.sms_notify_order_placed', true)
                ->where('settings.sms_notify_order_status', true)
                ->where('sms.provider', 'africastalking')
                ->where('sms.provider_label', "Africa's Talking")
                ->where('sms.environment', 'sandbox')
                ->where('sms.username', 'sandbox')
                ->where('sms.configured', false)
                ->where('sms.api_key_set', false)
                ->where('sms.api_key_hint', null)
                ->where('sms.api_key_source', null)
                ->where('sms.notifications.order_placed', true)
                ->where('sms.notifications.order_status', true)
                ->where('sms.providers.0.value', 'africastalking')
                ->where('sms.providers.1.value', 'log')
                ->where('sms.simulator_url', 'https://simulator.africastalking.com:1517/'));
    }

    public function test_admin_can_store_sandbox_credentials_encrypted_and_toggle_notifications(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'sms_sender_id' => 'VapeTest',
                'sms_api_key' => 'atsk_sandbox_1234567890',
                'sms_notify_order_status' => false,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Settings saved.');

        $stored = Setting::query()->where('key', 'sms.africastalking.api_key')->firstOrFail();
        $this->assertIsArray($stored->value);
        $this->assertArrayHasKey('encrypted', $stored->value);
        $this->assertStringNotContainsString('atsk_sandbox_1234567890', json_encode($stored->value));

        $settings = app(StoreSettings::class);
        $this->assertSame('africastalking', $settings->smsProvider());
        $this->assertSame('sandbox', $settings->smsEnvironment());
        $this->assertSame('sandbox', $settings->smsUsername());
        $this->assertSame('VapeTest', $settings->smsSenderId());
        $this->assertSame('atsk_sandbox_1234567890', $settings->smsApiKey());
        $this->assertTrue($settings->smsConfigured());
        $this->assertTrue($settings->smsNotificationEnabled('order_placed'));
        $this->assertFalse($settings->smsNotificationEnabled('order_status'));

        $status = $settings->smsStatus();
        $this->assertTrue($status['configured']);
        $this->assertTrue($status['api_key_set']);
        $this->assertSame('••••7890', $status['api_key_hint']);
        $this->assertSame('settings', $status['api_key_source']);

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertDontSee('atsk_sandbox_1234567890')
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.sms_username', 'sandbox')
                ->where('settings.sms_sender_id', 'VapeTest')
                ->where('settings.sms_notify_order_placed', true)
                ->where('settings.sms_notify_order_status', false)
                ->where('sms.configured', true)
                ->where('sms.api_key_hint', '••••7890')
                ->where('sms.api_key_source', 'settings')
                ->where('sms.sender_id', 'VapeTest'));
    }

    public function test_live_environment_requires_a_live_username(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'sms_environment' => 'live',
                'sms_username' => '',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors(['sms_username']);

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'sms_environment' => 'live',
                'sms_username' => 'sandbox',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'sms_username' => 'Use your live Africa\'s Talking account username, not “sandbox”.',
            ]);

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'sms_environment' => 'live',
                'sms_username' => 'vapecircuit',
                'sms_api_key' => 'atsk_live_1234567890',
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(StoreSettings::class);
        $this->assertSame('live', $settings->smsEnvironment());
        $this->assertSame('vapecircuit', $settings->smsUsername());
        $this->assertTrue($settings->smsConfigured());
    }

    public function test_sandbox_forces_the_sandbox_username(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'sms_environment' => 'sandbox',
                'sms_username' => 'someone-else',
                'sms_api_key' => 'atsk_sandbox_1234567890',
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(StoreSettings::class);
        $this->assertSame('sandbox', $settings->smsUsername());
        $this->assertSame('sandbox', Setting::query()->where('key', 'sms.username')->value('value'));
    }

    public function test_log_provider_is_rejected_in_production(): void
    {
        $admin = $this->admin();
        $this->app['env'] = 'production';
        $this->withoutMiddleware([PreventRequestForgery::class]);

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'sms_provider' => 'log',
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'sms_provider' => 'The log-only SMS provider is available in local and testing environments only.',
            ]);

        $this->assertSame('africastalking', app(StoreSettings::class)->smsProvider());
    }

    public function test_sender_id_is_validated_and_api_key_can_be_removed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload(['sms_sender_id' => 'Bad Id']))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'sms_sender_id' => 'The SMS sender ID must use letters and numbers only, with no spaces.',
            ]);

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload(['sms_sender_id' => 'TooLongSender']))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors([
                'sms_sender_id' => 'The SMS sender ID must be 11 characters or fewer.',
            ]);

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'sms_api_key' => 'atsk_sandbox_1234567890',
                'sms_sender_id' => 'VapeCircuit',
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(StoreSettings::class);
        $this->assertTrue($settings->smsConfigured());
        $this->assertSame('VapeCircuit', $settings->smsSenderId());

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'remove_sms_api_key' => true,
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(StoreSettings::class);
        $this->assertNull($settings->smsApiKey());
        $this->assertFalse($settings->smsConfigured());
        $this->assertFalse($settings->hasStoredSecret('sms.africastalking.api_key'));
        $this->assertSame('', $settings->smsSenderId() ?? '');
    }
}
