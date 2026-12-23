<?php

namespace Tests\Feature\Sms;

use App\Jobs\SendSmsCampaignBatch;
use App\Models\Order;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SmsCampaignTest extends TestCase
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
            'sms.campaign_batch_size' => 50,
        ]);
    }

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function useLogProvider(): void
    {
        app(StoreSettings::class)->set('sms.provider', 'log');
    }

    private function configureSandboxAfricaTalking(): void
    {
        $settings = app(StoreSettings::class);
        $settings->set('sms.provider', 'africastalking');
        $settings->set('sms.environment', 'sandbox');
        $settings->set('sms.username', 'sandbox');
        $settings->setSecret('sms.africastalking.api_key', 'atsk_sandbox_1234567890');
    }

    public function test_admin_sms_page_summarises_status_and_campaigns(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $campaign = SmsCampaign::query()->create([
            'user_id' => $admin->id,
            'title' => 'Weekend offers',
            'message' => 'Ten percent off this weekend.',
            'audience' => SmsCampaign::AUDIENCE_MANUAL,
            'status' => SmsCampaign::STATUS_COMPLETED,
            'total_recipients' => 2,
            'sent_count' => 2,
            'failed_count' => 0,
            'queued_at' => now(),
            'completed_at' => now(),
        ]);

        SmsMessage::query()->create([
            'campaign_id' => $campaign->id,
            'phone' => '+254712345678',
            'message' => $campaign->message,
            'kind' => SmsMessage::KIND_CAMPAIGN,
            'provider' => 'log',
            'status' => SmsMessage::STATUS_SENT,
            'segments' => 1,
            'sent_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/sms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/sms/index')
                ->where('sms.provider', 'log')
                ->where('sms.configured', true)
                ->where('limits.max_length', 640)
                ->where('audience.customers_count', 0)
                ->where('campaigns.total', 1)
                ->where('campaigns.data.0.title', 'Weekend offers')
                ->where('campaigns.data.0.audience_label', 'Manual list')
                ->where('campaigns.data.0.status_label', 'Completed')
                ->where('campaigns.data.0.sent_count', 2)
                ->where('campaigns.data.0.queued_count', 0)
                ->where('campaigns.data.0.url', route('admin.sms.show', ['campaign' => $campaign]))
                ->where('recent.0.phone', '+254712345678')
                ->where('recent.0.kind_label', 'Offer campaign'));

        $this->actingAs($admin)
            ->get("/admin/sms/campaigns/{$campaign->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/sms/show')
                ->where('campaign.id', $campaign->id)
                ->where('campaign.message', 'Ten percent off this weekend.')
                ->where('campaign.status', 'completed')
                ->where('messages.total', 1)
                ->where('messages.data.0.phone', '+254712345678')
                ->where('messages.data.0.status_label', 'Sent')
                ->where('index_url', route('admin.sms.index'))
                ->where('retry_url', route('admin.sms.retry', ['campaign' => $campaign])));
    }

    public function test_admin_can_create_and_process_a_manual_campaign(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $response = $this->actingAs($admin)->post('/admin/sms/campaigns', [
            'title' => 'Weekend offers',
            'audience' => 'manual',
            'manual_recipients' => "0712 345 678, +254712345678\n254 722 000 111; 0733000222",
            'message' => 'Vape Circuit: 10% off all pod kits this weekend.',
        ]);

        $campaign = SmsCampaign::query()->sole();
        $response->assertRedirect("/admin/sms/campaigns/{$campaign->id}");
        $response->assertSessionHas('success', 'SMS campaign “Weekend offers” queued for 3 recipients.');

        $campaign->refresh();
        $this->assertSame($admin->id, $campaign->user_id);
        $this->assertSame(SmsCampaign::AUDIENCE_MANUAL, $campaign->audience);
        $this->assertSame(SmsCampaign::STATUS_COMPLETED, $campaign->status);
        $this->assertSame(3, $campaign->total_recipients);
        $this->assertSame(3, $campaign->sent_count);
        $this->assertSame(0, $campaign->failed_count);
        $this->assertNotNull($campaign->queued_at);
        $this->assertNotNull($campaign->completed_at);

        $messages = $campaign->messages;
        $this->assertCount(3, $messages);
        $this->assertEqualsCanonicalizing(
            ['+254712345678', '+254722000111', '+254733000222'],
            $messages->pluck('phone')->all(),
        );
        $this->assertTrue($messages->every(fn (SmsMessage $message): bool => $message->status === SmsMessage::STATUS_SENT
            && $message->kind === SmsMessage::KIND_CAMPAIGN
            && $message->provider === 'log'
            && $message->sent_at !== null));
    }

    public function test_campaign_is_queued_and_dispatches_a_batch_job(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();
        Queue::fake();

        $response = $this->actingAs($admin)->post('/admin/sms/campaigns', [
            'title' => 'Queued offer',
            'audience' => 'manual',
            'manual_recipients' => '0712345678, 0722000111',
            'message' => 'Offer body message.',
        ]);

        $campaign = SmsCampaign::query()->sole();
        $response->assertRedirect("/admin/sms/campaigns/{$campaign->id}");

        $this->assertSame(SmsCampaign::STATUS_QUEUED, $campaign->status);
        $this->assertSame(2, $campaign->total_recipients);
        $this->assertSame(0, $campaign->sent_count);
        $this->assertSame(2, $campaign->messages()->where('status', SmsMessage::STATUS_QUEUED)->count());

        Queue::assertPushed(SendSmsCampaignBatch::class, fn (SendSmsCampaignBatch $job): bool => $job->campaignId === $campaign->id);
    }

    public function test_customer_audience_uses_unique_valid_phones_from_active_orders(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $orders = [
            [Order::STATUS_PAID, '0712 345 678'],
            [Order::STATUS_DELIVERED, '+254712345678'],
            [Order::STATUS_PROCESSING, '0722000111'],
            [Order::STATUS_PENDING_PAYMENT, '0700000001'],
            [Order::STATUS_PAYMENT_REVIEW, '0700000002'],
            [Order::STATUS_EXPIRED, '0700000003'],
            [Order::STATUS_CANCELLED, '0700000004'],
            [Order::STATUS_REFUNDED, '0733000222'],
            [Order::STATUS_PAID, 'not-a-phone'],
        ];

        foreach ($orders as [$status, $phone]) {
            Order::factory()->create([
                'status' => $status,
                'customer_phone' => $phone,
            ]);
        }

        $this->actingAs($admin)
            ->get('/admin/sms')
            ->assertInertia(fn (Assert $page) => $page->where('audience.customers_count', 3));

        $response = $this->actingAs($admin)->post('/admin/sms/campaigns', [
            'title' => 'Customer offer',
            'audience' => 'customers',
            'message' => 'Thanks for shopping with us.',
        ]);

        $campaign = SmsCampaign::query()->sole();
        $response->assertRedirect("/admin/sms/campaigns/{$campaign->id}");

        $this->assertSame(SmsCampaign::AUDIENCE_CUSTOMERS, $campaign->audience);
        $this->assertSame(3, $campaign->total_recipients);
        $this->assertEqualsCanonicalizing(
            ['+254712345678', '+254722000111', '+254733000222'],
            $campaign->messages()->pluck('phone')->all(),
        );
    }

    public function test_customer_audience_with_no_eligible_orders_shows_a_clear_error(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        Order::factory()->create(['status' => Order::STATUS_CANCELLED, 'customer_phone' => '0712345678']);

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/campaigns', [
                'title' => 'Nobody',
                'audience' => 'customers',
                'message' => 'Hello?',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHasErrors([
                'audience' => 'No past customers match this audience segment (opted-out numbers are excluded).',
            ]);

        $this->assertDatabaseCount('sms_campaigns', 0);
    }

    public function test_manual_campaign_validates_recipients_and_configured_provider(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/campaigns', [
                'title' => 'Bad list',
                'audience' => 'manual',
                'manual_recipients' => '0712345678, bad-number, 0722000111, 123',
                'message' => 'Offer body message.',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHasErrors([
                'manual_recipients' => 'These entries are not valid phone numbers: bad-number, 123.',
            ]);

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/campaigns', [
                'title' => 'Empty list',
                'audience' => 'manual',
                'manual_recipients' => '   ',
                'message' => 'Offer body message.',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHasErrors([
                'manual_recipients' => 'No eligible recipients remain — numbers may be invalid or opted out.',
            ]);

        $this->assertDatabaseCount('sms_campaigns', 0);

        app(StoreSettings::class)->set('sms.provider', 'africastalking');
        $this->assertSame('africastalking', app(StoreSettings::class)->smsProvider());
        $this->assertNull(app(StoreSettings::class)->smsApiKey());
        $this->assertFalse(app(StoreSettings::class)->smsConfigured());

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/campaigns', [
                'title' => 'Unconfigured',
                'audience' => 'manual',
                'manual_recipients' => '0712345678',
                'message' => 'Offer body message.',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHasErrors([
                'message' => "SMS is not configured yet. Add your Africa's Talking API key in Admin Settings → SMS before sending a campaign.",
            ]);

        $this->assertDatabaseCount('sms_campaigns', 0);
    }

    public function test_campaign_message_length_is_validated(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/campaigns', [
                'title' => 'Too long',
                'audience' => 'manual',
                'manual_recipients' => '0712345678',
                'message' => str_repeat('a', 641),
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHasErrors([
                'message' => 'Keep the offer message under 640 characters.',
            ]);
    }

    public function test_retry_requeues_only_failed_messages_and_sends_them(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $campaign = SmsCampaign::query()->create([
            'user_id' => $admin->id,
            'title' => 'Retry offer',
            'message' => 'Retry message body.',
            'audience' => SmsCampaign::AUDIENCE_MANUAL,
            'status' => SmsCampaign::STATUS_FAILED,
            'total_recipients' => 3,
            'sent_count' => 1,
            'failed_count' => 2,
            'queued_at' => now()->subMinutes(10),
            'completed_at' => now()->subMinutes(9),
        ]);

        $sentAt = now()->subMinutes(9);
        $sentMessage = SmsMessage::query()->create([
            'campaign_id' => $campaign->id,
            'phone' => '+254712345678',
            'message' => $campaign->message,
            'kind' => SmsMessage::KIND_CAMPAIGN,
            'provider' => 'log',
            'status' => SmsMessage::STATUS_SENT,
            'segments' => 1,
            'provider_message_id' => 'log-original',
            'sent_at' => $sentAt,
        ]);
        SmsMessage::query()->create([
            'campaign_id' => $campaign->id,
            'phone' => '+254722000111',
            'message' => $campaign->message,
            'kind' => SmsMessage::KIND_CAMPAIGN,
            'provider' => 'log',
            'status' => SmsMessage::STATUS_FAILED,
            'segments' => 1,
            'error' => 'First failure',
        ]);
        SmsMessage::query()->create([
            'campaign_id' => $campaign->id,
            'phone' => '+254733000222',
            'message' => $campaign->message,
            'kind' => SmsMessage::KIND_CAMPAIGN,
            'provider' => 'log',
            'status' => SmsMessage::STATUS_FAILED,
            'segments' => 1,
            'error' => 'Second failure',
        ]);

        $this->actingAs($admin)
            ->from("/admin/sms/campaigns/{$campaign->id}")
            ->post("/admin/sms/campaigns/{$campaign->id}/retry")
            ->assertRedirect("/admin/sms/campaigns/{$campaign->id}")
            ->assertSessionHas('success', 'Retrying 2 failed SMS messages.');

        $campaign->refresh();
        $this->assertSame(SmsCampaign::STATUS_COMPLETED, $campaign->status);
        $this->assertSame(3, $campaign->sent_count);
        $this->assertSame(0, $campaign->failed_count);
        $this->assertNotNull($campaign->completed_at);
        $this->assertSame(0, $campaign->messages()->where('status', SmsMessage::STATUS_QUEUED)->count());
        $this->assertSame(0, $campaign->messages()->where('status', SmsMessage::STATUS_FAILED)->count());

        $sentMessage->refresh();
        $this->assertSame('log-original', $sentMessage->provider_message_id);
        $this->assertSame($sentAt->toDateTimeString(), $sentMessage->sent_at?->toDateTimeString());
    }

    public function test_retry_with_no_failed_messages_reports_info(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $campaign = SmsCampaign::query()->create([
            'user_id' => $admin->id,
            'title' => 'Complete offer',
            'message' => 'All done.',
            'audience' => SmsCampaign::AUDIENCE_MANUAL,
            'status' => SmsCampaign::STATUS_COMPLETED,
            'total_recipients' => 0,
            'sent_count' => 0,
            'failed_count' => 0,
        ]);

        $this->actingAs($admin)
            ->from("/admin/sms/campaigns/{$campaign->id}")
            ->post("/admin/sms/campaigns/{$campaign->id}/retry")
            ->assertRedirect("/admin/sms/campaigns/{$campaign->id}")
            ->assertSessionHas('info', 'There are no failed SMS messages to retry.');
    }

    public function test_test_sms_endpoint_sends_via_africa_talking_sandbox(): void
    {
        $admin = $this->admin();
        $this->configureSandboxAfricaTalking();

        Http::fake([
            'https://api.sandbox.africastalking.com/version1/messaging' => Http::response([
                'SMSMessageData' => [
                    'Message' => 'Sent to 1/1 Total Cost: KES 0.8000',
                    'Recipients' => [[
                        'number' => '+254712345678',
                        'status' => 'Success',
                        'statusCode' => 101,
                        'messageId' => 'ATXid_test_1',
                    ]],
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/test', [
                'phone' => '0712 345 678',
                'message' => 'Hello from the test form.',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHas('success', 'Test SMS sent to +254712345678 (message ID ATXid_test_1).');

        $message = SmsMessage::query()->sole();
        $this->assertSame('+254712345678', $message->phone);
        $this->assertSame(SmsMessage::KIND_TEST, $message->kind);
        $this->assertSame(SmsMessage::STATUS_SENT, $message->status);
        $this->assertSame('africastalking', $message->provider);
        $this->assertSame('ATXid_test_1', $message->provider_message_id);
        $this->assertSame('Success', $message->provider_status);
        $this->assertSame($admin->id, $message->user_id);
        $this->assertNotNull($message->sent_at);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.sandbox.africastalking.com/version1/messaging'
            && $request->hasHeader('apiKey', 'atsk_sandbox_1234567890')
            && $request['username'] === 'sandbox'
            && $request['to'] === '+254712345678'
            && $request['message'] === 'Hello from the test form.');
    }

    public function test_test_sms_endpoint_surfaces_provider_failure_and_validates_input(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/test', [
                'phone' => '0712 345 678',
                'message' => 'Hello',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHasErrors([
                'phone' => "SMS is not configured yet. Add your Africa's Talking API key in Admin Settings → SMS.",
            ]);

        $this->configureSandboxAfricaTalking();

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/test', [
                'phone' => 'bad',
                'message' => 'Hello',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHasErrors([
                'phone' => "Enter a valid mobile number, e.g. 0712 345 678 or the simulated number from the Africa's Talking simulator.",
            ]);

        Http::fake([
            '*' => Http::response([
                'SMSMessageData' => [
                    'Message' => 'Sent to 0/1',
                    'Recipients' => [[
                        'number' => '+254712345678',
                        'status' => 'InvalidSenderId',
                        'statusCode' => 403,
                        'messageId' => 'ATXid_rejected',
                    ]],
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->from('/admin/sms')
            ->post('/admin/sms/test', [
                'phone' => '0712345678',
                'message' => 'Hello',
            ])
            ->assertRedirect('/admin/sms')
            ->assertSessionHas('error', 'Test SMS failed: InvalidSenderId');

        $message = SmsMessage::query()->sole();
        $this->assertSame(SmsMessage::STATUS_FAILED, $message->status);
        $this->assertSame('InvalidSenderId', $message->error);
        $this->assertNull($message->sent_at);
    }

    public function test_sms_test_command_sends_through_the_configured_provider(): void
    {
        $this->useLogProvider();

        $this->artisan('app:sms-test', [
            'phone' => '0712345678',
            '--message' => 'Command test message',
        ])
            ->expectsOutputToContain('Log only (no SMS sent)')
            ->expectsOutputToContain('Test SMS sent to +254712345678')
            ->assertSuccessful();

        $message = SmsMessage::query()->sole();
        $this->assertSame(SmsMessage::KIND_TEST, $message->kind);
        $this->assertSame(SmsMessage::STATUS_SENT, $message->status);
        $this->assertSame('Command test message', $message->message);
    }
}
