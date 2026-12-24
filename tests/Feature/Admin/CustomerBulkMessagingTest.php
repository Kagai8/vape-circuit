<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendSmsCampaignBatch;
use App\Mail\Customers\BulkMessageMail;
use App\Models\AdminActivityLog;
use App\Models\Order;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Models\SmsOptOut;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerBulkMessagingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create(['name' => 'Admin Owner', 'email' => 'admin@vape.test']);
        $admin->assignRole('admin');

        return $admin;
    }

    private function staff(): User
    {
        $staff = User::factory()->create(['name' => 'Staff Member', 'email' => 'staff@vape.test']);
        $staff->assignRole('staff');

        return $staff;
    }

    private function useLogProvider(): void
    {
        app(StoreSettings::class)->set('sms.provider', 'log');
    }

    public function test_customers_index_exposes_bulk_actions_for_managers(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $this->useLogProvider();

        Order::factory()->paid()->create([
            'customer_name' => 'Jane Wanjiku',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254712345678',
        ]);

        $this->actingAs($admin)
            ->get('/admin/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/customers/index')
                ->where('can_manage', true)
                ->where('bulk_sms_url', route('admin.customers.bulk-sms'))
                ->where('bulk_email_url', route('admin.customers.bulk-email'))
                ->where('sms_configured', true)
                ->where('sms_max_length', 640)
                ->where('customers.total', 1)
                ->where('customers.data.0.customer_key', 'jane@example.com'));

        $this->actingAs($staff)
            ->get('/admin/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/customers/index')
                ->where('can_manage', true)
                ->where('sms_configured', true));
    }

    public function test_admin_can_queue_bulk_sms_for_selected_customers_only(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();
        Queue::fake();

        Order::factory()->paid()->create([
            'customer_name' => 'Jane Wanjiku',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '0712345678',
            'placed_at' => now()->subDay(),
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Peter Otieno',
            'customer_email' => 'peter@example.com',
            'customer_phone' => '0700000000',
            'placed_at' => now()->subDays(3),
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Peter Otieno',
            'customer_email' => 'peter@example.com',
            'customer_phone' => '0722000111',
            'placed_at' => now(),
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Opted Out',
            'customer_email' => 'optout@example.com',
            'customer_phone' => '0733000222',
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Bad Phone',
            'customer_email' => 'badphone@example.com',
            'customer_phone' => 'not-a-phone',
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Unselected Person',
            'customer_email' => 'unselected@example.com',
            'customer_phone' => '0744000333',
        ]);

        SmsOptOut::query()->create(['phone' => '+254733000222']);

        $response = $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => [
                    'jane@example.com',
                    'JANE@example.com',
                    'peter@example.com',
                    'optout@example.com',
                    'badphone@example.com',
                    'missing@example.com',
                ],
                'title' => 'Selected customers offer',
                'message' => 'Vape Circuit: weekend deals are live on the site.',
            ]);

        $response->assertRedirect('/admin/customers');
        $response->assertSessionHasNoErrors();

        $campaign = SmsCampaign::query()->sole();
        $this->assertSame($admin->id, $campaign->user_id);
        $this->assertSame('Selected customers offer', $campaign->title);
        $this->assertSame(SmsCampaign::AUDIENCE_SELECTED, $campaign->audience);
        $this->assertSame(SmsCampaign::STATUS_QUEUED, $campaign->status);
        $this->assertSame(2, $campaign->total_recipients);

        $messages = $campaign->messages()->get();
        $this->assertCount(2, $messages);
        $this->assertEqualsCanonicalizing(
            ['+254712345678', '+254722000111'],
            $messages->pluck('phone')->all(),
        );
        $this->assertTrue($messages->every(fn (SmsMessage $message): bool => $message->status === SmsMessage::STATUS_QUEUED
            && $message->kind === SmsMessage::KIND_CAMPAIGN));
        $this->assertDatabaseMissing('sms_messages', ['phone' => '+254733000222']);
        $this->assertDatabaseMissing('sms_messages', ['phone' => '+254744000333']);

        Queue::assertPushed(
            SendSmsCampaignBatch::class,
            fn (SendSmsCampaignBatch $job): bool => $job->campaignId === $campaign->id,
        );

        $response->assertSessionHas(
            'success',
            'SMS campaign “Selected customers offer” queued for 2 recipients. 2 selected customers were skipped (no valid phone or opted out).',
        );

        $log = AdminActivityLog::query()->where('action', 'customer.bulk_sms')->sole();
        $this->assertSame($campaign->id, $log->subject_id);
        $this->assertSame(4, $log->properties['selected_count']);
        $this->assertSame(2, $log->properties['recipient_count']);
        $this->assertSame(2, $log->properties['skipped_count']);
    }

    public function test_bulk_sms_uses_a_default_campaign_name_when_none_is_given(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();
        Queue::fake();

        Order::factory()->paid()->create([
            'customer_email' => 'jane@example.com',
            'customer_phone' => '0712345678',
        ]);

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => ['jane@example.com'],
                'message' => 'A short update for you.',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasNoErrors();

        $campaign = SmsCampaign::query()->sole();
        $this->assertSame('Customer SMS — '.now()->timezone(config('app.timezone'))->format('j M Y'), $campaign->title);
        $this->assertSame(1, $campaign->total_recipients);
    }

    public function test_bulk_sms_requires_configured_provider_and_eligible_recipients(): void
    {
        $admin = $this->admin();

        Order::factory()->paid()->create([
            'customer_email' => 'jane@example.com',
            'customer_phone' => '0712345678',
        ]);

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => ['jane@example.com'],
                'message' => 'Hello there.',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors([
                'message' => "SMS is not configured yet. Add your Africa's Talking API key in Admin Settings → SMS before sending a campaign.",
            ]);

        $this->assertDatabaseCount('sms_campaigns', 0);

        $this->useLogProvider();
        SmsOptOut::query()->create(['phone' => '+254712345678']);

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => ['jane@example.com'],
                'message' => 'Hello there.',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors([
                'customers' => 'None of the selected customers can receive SMS — they have no valid phone number or have opted out.',
            ]);

        $this->assertDatabaseCount('sms_campaigns', 0);
    }

    public function test_bulk_sms_validates_selection_and_message(): void
    {
        $admin = $this->admin();
        $this->useLogProvider();

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => [],
                'message' => '',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors(['customers', 'message']);

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => ['jane@example.com'],
                'title' => str_repeat('a', 121),
                'message' => str_repeat('b', 641),
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors([
                'title' => 'Keep the campaign name under 120 characters.',
                'message' => 'Keep the SMS message under 640 characters.',
            ]);

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => ['missing@example.com'],
                'message' => 'A short valid message.',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors([
                'customers' => 'None of the selected customers were found. Refresh the page and try again.',
            ]);

        $this->assertDatabaseCount('sms_campaigns', 0);
    }

    public function test_admin_can_queue_bulk_email_for_selected_customers(): void
    {
        $admin = $this->admin();
        Mail::fake();

        Order::factory()->paid()->create([
            'customer_name' => 'Old Jane Name',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254712345678',
            'placed_at' => now()->subDays(4),
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Jane Wanjiku',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254712345678',
            'placed_at' => now(),
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Peter Otieno',
            'customer_email' => 'peter@example.com',
            'customer_phone' => '+254722000111',
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Unselected Person',
            'customer_email' => 'unselected@example.com',
            'customer_phone' => '+254744000333',
        ]);

        $response = $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/email', [
                'customers' => [
                    'jane@example.com',
                    'JANE@EXAMPLE.COM',
                    'peter@example.com',
                    'missing@example.com',
                ],
                'subject' => 'Weekend offers at Vape Circuit',
                'message' => "Hello there,\r\n\r\n20% off all e-liquids this weekend.\nUse code VC20 at checkout.",
            ]);

        $response->assertRedirect('/admin/customers');
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas(
            'success',
            'Email queued for 2 customers with subject “Weekend offers at Vape Circuit”. Emails can take a minute and may land in Spam/Junk — ask customers to check there.',
        );

        Mail::assertQueued(BulkMessageMail::class, 2);
        Mail::assertNotQueued(
            BulkMessageMail::class,
            fn (BulkMessageMail $mail): bool => $mail->hasTo('unselected@example.com'),
        );

        Mail::assertQueued(BulkMessageMail::class, function (BulkMessageMail $mail): bool {
            return $mail->hasTo('jane@example.com')
                && $mail->recipientName === 'Jane Wanjiku'
                && $mail->subjectLine === 'Weekend offers at Vape Circuit'
                && $mail->messageBody === "Hello there,\n\n20% off all e-liquids this weekend.\nUse code VC20 at checkout."
                && $mail->envelope()->subject === 'Weekend offers at Vape Circuit';
        });
        Mail::assertQueued(BulkMessageMail::class, function (BulkMessageMail $mail): bool {
            return $mail->hasTo('peter@example.com')
                && $mail->recipientName === 'Peter Otieno'
                && $mail->subjectLine === 'Weekend offers at Vape Circuit';
        });

        $mail = Mail::queued(BulkMessageMail::class)
            ->first(fn (BulkMessageMail $item): bool => $item->hasTo('jane@example.com'));
        $this->assertNotNull($mail);
        $html = $mail->render();
        $this->assertStringContainsString('Hi Jane Wanjiku,', $html);
        $this->assertStringContainsString('Weekend offers at Vape Circuit', $html);
        $this->assertStringContainsString('20% off all e-liquids this weekend.', $html);
        $this->assertStringContainsString('Check your', $html);
        $this->assertStringContainsString('Spam', $html);
        $this->assertStringContainsString('Junk', $html);
        $this->assertStringContainsString('Visit Vape Circuit', $html);

        $log = AdminActivityLog::query()->where('action', 'customer.bulk_email')->sole();
        $this->assertSame('Weekend offers at Vape Circuit', $log->properties['subject']);
        $this->assertSame(2, $log->properties['selected_count']);
        $this->assertSame(2, $log->properties['queued_count']);
        $this->assertSame(0, $log->properties['failed_count']);
    }

    public function test_bulk_email_validates_selection_subject_and_message(): void
    {
        $admin = $this->admin();
        Mail::fake();

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/email', [
                'customers' => [],
                'subject' => '',
                'message' => '',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors([
                'customers' => 'Select at least one customer before sending an email.',
                'subject' => 'Write an email subject before sending.',
                'message' => 'Write the email message before sending.',
            ]);

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/email', [
                'customers' => ['jane@example.com'],
                'subject' => str_repeat('s', 151),
                'message' => str_repeat('m', 5001),
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors([
                'subject' => 'Keep the email subject under 150 characters.',
                'message' => 'Keep the email message under 5000 characters.',
            ]);

        $this->actingAs($admin)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/email', [
                'customers' => ['missing@example.com'],
                'subject' => 'Valid subject',
                'message' => 'Valid message body.',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasErrors([
                'customers' => 'None of the selected customers were found. Refresh the page and try again.',
            ]);

        Mail::assertNothingQueued();
    }

    public function test_staff_with_customers_manage_can_send_bulk_email_and_sms(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $this->useLogProvider();
        Queue::fake();
        Mail::fake();

        Order::factory()->paid()->create([
            'customer_name' => 'Jane Wanjiku',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '0712345678',
        ]);

        $this->actingAs($staff)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/sms', [
                'customers' => ['jane@example.com'],
                'message' => 'Staff update message.',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasNoErrors();

        $this->actingAs($staff)
            ->from('/admin/customers')
            ->post('/admin/customers/bulk/email', [
                'customers' => ['jane@example.com'],
                'subject' => 'Staff update',
                'message' => 'Hello from the team.',
            ])
            ->assertRedirect('/admin/customers')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sms_campaigns', 1);
        Mail::assertQueued(BulkMessageMail::class, 1);
        $this->assertSame($staff->id, SmsCampaign::query()->sole()->user_id);
    }
}
