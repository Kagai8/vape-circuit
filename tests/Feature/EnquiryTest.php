<?php

namespace Tests\Feature;

use App\Mail\Enquiries\EnquiryAcknowledgementMail;
use App\Mail\Enquiries\EnquiryReceivedAdminAlert;
use App\Mail\Enquiries\EnquiryReplyMail;
use App\Models\Enquiry;
use App\Models\EnquiryReply;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EnquiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function contactPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Wanjiku Njoroge',
            'email' => 'Wanjiku@Example.com',
            'phone' => '+254 712 345 678',
            'subject' => 'Product advice',
            'message' => 'I need help choosing a pod kit for the week.',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeEnquiry(array $overrides = []): Enquiry
    {
        return Enquiry::query()->create(array_merge([
            'name' => 'Wanjiku Njoroge',
            'email' => 'wanjiku@example.com',
            'phone' => '+254712345678',
            'subject' => 'Product advice',
            'message' => 'I need help choosing a pod kit for the week.',
            'status' => Enquiry::STATUS_NEW,
        ], $overrides));
    }

    private function staff(): User
    {
        $staff = User::factory()->create(['name' => 'Amina Otieno', 'email' => 'staff@vapecircuit.co.ke']);
        $staff->assignRole('staff');

        return $staff;
    }

    private function admin(string $name, string $email): User
    {
        $admin = User::factory()->create(['name' => $name, 'email' => $email]);
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_contact_page_shows_pickup_details_and_contact_seo(): void
    {
        app(StoreSettings::class)->setMany([
            'pickup.name' => 'Vape Circuit Store',
            'pickup.phone' => '+254711223344',
            'pickup.address' => 'Westlands Road, Westlands',
            'pickup.city' => 'Nairobi',
            'contact.email' => 'orders@vapecircuit.co.ke',
        ]);

        $response = $this->get('/contact');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Contact')
            ->where('pickup', [
                'name' => 'Vape Circuit Store',
                'phone' => '+254711223344',
                'building' => '',
                'address' => 'Westlands Road, Westlands',
                'area' => '',
                'city' => 'Nairobi',
            ])
            ->where('seo.title', 'Contact us')
            ->where('seo.canonical', url('/contact'))
            ->where('seo.type', 'website')
            ->where('seo.noindex', false));

        $props = $response->viewData('page')['props'];

        $this->assertStringContainsString('orders@vapecircuit.co.ke', $props['seo']['description']);
        $this->assertSame('BreadcrumbList', $props['seo']['json_ld'][0]['@type']);
        $this->assertSame('ContactPage', $props['seo']['json_ld'][1]['@type']);
    }

    public function test_contact_form_validates_required_fields(): void
    {
        $this->from('/contact')->post('/contact', [
            'name' => '',
            'email' => 'not-an-email',
            'subject' => '',
            'message' => 'short',
        ])->assertRedirect('/contact')->assertSessionHasErrors([
            'name',
            'email',
            'subject',
            'message',
        ]);

        $this->assertDatabaseCount('enquiries', 0);
        Mail::assertNothingQueued();
    }

    public function test_contact_submission_stores_enquiry_and_sends_customer_and_admin_emails(): void
    {
        app(StoreSettings::class)->setMany([
            'contact.email' => 'orders@vapecircuit.co.ke',
        ]);

        // Duplicate of the contact address (case-insensitive) should only receive one alert.
        $this->admin('Owner One', 'ORDERS@vapecircuit.co.ke');
        $this->admin('Owner Two', 'ops@vapecircuit.co.ke');
        $staff = $this->staff();

        $response = $this->from('/contact')->post('/contact', $this->contactPayload());

        $response->assertRedirect('/contact')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Thanks — your message has been received. We will reply within one business day.');

        $enquiry = Enquiry::query()->sole();

        $this->assertSame('Wanjiku Njoroge', $enquiry->name);
        $this->assertSame('wanjiku@example.com', $enquiry->email);
        $this->assertSame('+254 712 345 678', $enquiry->phone);
        $this->assertSame('Product advice', $enquiry->subject);
        $this->assertSame('I need help choosing a pod kit for the week.', $enquiry->message);
        $this->assertSame(Enquiry::STATUS_NEW, $enquiry->status);

        $adminMails = Mail::queued(EnquiryReceivedAdminAlert::class);
        $this->assertCount(2, $adminMails);
        $this->assertTrue($adminMails->contains(fn (EnquiryReceivedAdminAlert $mail): bool => $mail->hasTo('orders@vapecircuit.co.ke')));
        $this->assertTrue($adminMails->contains(fn (EnquiryReceivedAdminAlert $mail): bool => $mail->hasTo('ops@vapecircuit.co.ke')));
        $this->assertFalse($adminMails->contains(fn (EnquiryReceivedAdminAlert $mail): bool => $mail->hasTo($staff->email)));

        Mail::assertQueuedCount(3);
        Mail::assertQueued(EnquiryAcknowledgementMail::class, fn (EnquiryAcknowledgementMail $mail): bool => $mail->hasTo('wanjiku@example.com') && $mail->enquiry->is($enquiry));
    }

    public function test_enquiry_acknowledgement_and_admin_alert_emails_render_branded_content(): void
    {
        app(StoreSettings::class)->setMany([
            'contact.email' => 'orders@vapecircuit.co.ke',
        ]);

        $enquiry = $this->makeEnquiry();

        $ackHtml = (new EnquiryAcknowledgementMail($enquiry))->render();
        $this->assertStringContainsString('Thanks, Wanjiku Njoroge', $ackHtml);
        $this->assertStringContainsString('Product advice', $ackHtml);
        $this->assertStringContainsString('I need help choosing a pod kit for the week.', $ackHtml);
        $this->assertStringContainsString('orders@vapecircuit.co.ke', $ackHtml);
        $this->assertStringContainsString('You received this email because you contacted Vape Circuit.', $ackHtml);

        $alert = new EnquiryReceivedAdminAlert($enquiry);
        $alertHtml = $alert->render();
        $this->assertStringContainsString('New enquiry from Wanjiku Njoroge', $alertHtml);
        $this->assertStringContainsString('wanjiku@example.com', $alertHtml);
        $this->assertStringContainsString('Open in admin inbox', $alertHtml);
        $this->assertStringContainsString('/admin/enquiries/'.$enquiry->id, $alertHtml);
        $this->assertStringContainsString('I need help choosing a pod kit for the week.', $alertHtml);
        $this->assertStringContainsString('sent to the store contact email and Administrator accounts', $alertHtml);

        $replyTo = $alert->envelope()->replyTo;
        $this->assertNotEmpty($replyTo);
        $this->assertSame('wanjiku@example.com', $replyTo[0]->address);
    }

    public function test_honeypot_submissions_are_silently_accepted_without_storing_or_emailing(): void
    {
        $response = $this->from('/contact')->post('/contact', $this->contactPayload([
            'website' => 'https://spam-bot.example',
            'email' => 'not-even-valid',
            'message' => '',
        ]));

        $response->assertRedirect('/contact')
            ->assertSessionHas('success', 'Thanks — your message has been received.');

        $this->assertDatabaseCount('enquiries', 0);
        Mail::assertNothingQueued();
    }

    public function test_contact_form_is_rated_limited_to_five_submissions_per_minute(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->from('/contact')->post('/contact', $this->contactPayload([
                'email' => "visitor{$i}@example.com",
                'message' => "Message number {$i} asking about pod kits.",
            ]))->assertRedirect('/contact')->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('enquiries', 5);

        $this->from('/contact')->post('/contact', $this->contactPayload([
            'email' => 'visitor6@example.com',
            'message' => 'Message number 6 asking about pod kits.',
        ]))->assertStatus(429);

        $this->assertDatabaseCount('enquiries', 5);
        Mail::assertQueuedCount(10);
    }

    public function test_admin_inbox_lists_filters_and_shows_enquiries(): void
    {
        $staff = $this->staff();
        $new = $this->makeEnquiry(['subject' => 'Menthol pods', 'name' => 'Alice Wanjiru', 'email' => 'alice@example.com']);
        $replied = $this->makeEnquiry(['status' => Enquiry::STATUS_REPLIED, 'subject' => 'Order status', 'name' => 'Brian Otieno', 'email' => 'brian@example.com']);
        $closed = $this->makeEnquiry(['status' => Enquiry::STATUS_CLOSED, 'subject' => 'Wholesale enquiry', 'name' => 'Cynthia Mwende', 'email' => 'cynthia@example.com']);
        EnquiryReply::query()->create([
            'enquiry_id' => $replied->id,
            'user_id' => $staff->id,
            'subject' => 'Re: Order status',
            'body' => 'Your order is on its way.',
        ]);

        $this->actingAs($staff)->get('/admin/enquiries')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/enquiries/index')
                ->has('enquiries.data', 3)
                ->where('counts.all', 3)
                ->where('counts.new', 1)
                ->where('counts.replied', 1)
                ->where('counts.closed', 1)
                ->where('statuses.0.value', 'new')
                ->where('enquiries.data', function ($rows) use ($closed): bool {
                    $row = collect($rows)->firstWhere('id', $closed->id);

                    return $row !== null
                        && $row['status_label'] === 'Closed'
                        && str_contains($row['url'], "/admin/enquiries/{$closed->id}");
                }));

        $this->actingAs($staff)->get('/admin/enquiries?status=new')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('enquiries.data', 1)
                ->where('enquiries.data.0.id', $new->id)
                ->where('counts.all', 3)
                ->where('filters.status', 'new'));

        $this->actingAs($staff)->get('/admin/enquiries?q=menthol')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('enquiries.data', 1)
                ->where('enquiries.data.0.subject', 'Menthol pods')
                ->where('filters.q', 'menthol'));

        $this->actingAs($staff)->get("/admin/enquiries/{$replied->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/enquiries/show')
                ->where('enquiry.id', $replied->id)
                ->where('enquiry.email', 'brian@example.com')
                ->where('enquiry.status', 'replied')
                ->where('enquiry.status_label', 'Replied')
                ->has('enquiry.replies', 1)
                ->where('enquiry.replies.0.subject', 'Re: Order status')
                ->where('enquiry.replies.0.user_name', 'Amina Otieno')
                ->where('indexUrl', url('/admin/enquiries')));
    }

    public function test_staff_can_reply_to_an_enquiry_and_customer_receives_branded_email(): void
    {
        app(StoreSettings::class)->setMany([
            'contact.email' => 'orders@vapecircuit.co.ke',
        ]);

        $staff = $this->staff();
        $enquiry = $this->makeEnquiry(['subject' => 'Product advice']);
        $url = "/admin/enquiries/{$enquiry->id}";

        $response = $this->actingAs($staff)
            ->from($url)
            ->post("{$url}/reply", [
                'subject' => '   ',
                'body' => 'Yes — the starter kit is back in stock today.',
            ]);

        $response->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Reply sent to wanjiku@example.com.');

        $enquiry->refresh();
        $reply = EnquiryReply::query()->sole();

        $this->assertSame($enquiry->id, $reply->enquiry_id);
        $this->assertSame($staff->id, $reply->user_id);
        $this->assertSame('Re: Product advice', $reply->subject);
        $this->assertSame('Yes — the starter kit is back in stock today.', $reply->body);

        $this->assertSame(Enquiry::STATUS_REPLIED, $enquiry->status);
        $this->assertNotNull($enquiry->replied_at);
        $this->assertSame($staff->id, $enquiry->replied_by_id);
        $this->assertSame('Yes — the starter kit is back in stock today.', $enquiry->reply_body);

        Mail::assertQueuedCount(1);
        Mail::assertQueued(EnquiryReplyMail::class, function (EnquiryReplyMail $mail) use ($enquiry, $reply): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->enquiry->is($enquiry)
                && $mail->reply->is($reply)
                && $mail->envelope()->subject === 'Re: Product advice';
        });

        $html = (new EnquiryReplyMail($enquiry, $reply))->render();
        $this->assertStringContainsString('Re: Product advice', $html);
        $this->assertStringContainsString('Hi Wanjiku Njoroge', $html);
        $this->assertStringContainsString('Yes — the starter kit is back in stock today.', $html);
        $this->assertStringContainsString('Product advice', $html);
        $this->assertStringContainsString('orders@vapecircuit.co.ke', $html);

        $this->actingAs($staff)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('enquiry.status', 'replied')
            ->where('enquiry.replied_by_name', 'Amina Otieno')
            ->has('enquiry.replies', 1)
            ->where('enquiry.replies.0.body', 'Yes — the starter kit is back in stock today.'));

        $this->actingAs($staff)
            ->from($url)
            ->post("{$url}/reply", ['subject' => 'Re: Product advice', 'body' => ''])
            ->assertRedirect($url)
            ->assertSessionHasErrors('body');

        Mail::assertQueuedCount(1);
        $this->assertSame(1, EnquiryReply::query()->count());
    }

    public function test_staff_can_update_enquiry_status(): void
    {
        $staff = $this->staff();
        $enquiry = $this->makeEnquiry();
        $url = "/admin/enquiries/{$enquiry->id}";

        $this->actingAs($staff)
            ->from($url)
            ->patch("{$url}/status", ['status' => Enquiry::STATUS_CLOSED])
            ->assertRedirect($url)
            ->assertSessionHas('success', 'Enquiry marked as Closed.');

        $this->assertSame(Enquiry::STATUS_CLOSED, $enquiry->fresh()->status);

        $this->actingAs($staff)
            ->from($url)
            ->patch("{$url}/status", ['status' => 'archived'])
            ->assertRedirect($url)
            ->assertSessionHasErrors('status');

        $this->assertSame(Enquiry::STATUS_CLOSED, $enquiry->fresh()->status);
    }
}
