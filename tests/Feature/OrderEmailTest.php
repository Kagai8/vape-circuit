<?php

namespace Tests\Feature;

use App\Mail\NewOrderAdminAlert;
use App\Mail\OrderReceivedMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrderEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function placeOrder(string $customerEmail = 'wanjiku@example.com'): Order
    {
        $product = Product::factory()->withoutDefaultVariant()->create();
        $variant = $product->variants()->create([
            'name' => 'Menthol 20mg',
            'sku' => 'VC-MAIL-1',
            'price' => 2500,
            'compare_at_price' => null,
            'stock' => 5,
            'is_active' => true,
            'option_signature' => '',
            'position' => 0,
        ]);

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 2])
            ->assertSessionHasNoErrors();

        $this->post('/checkout', [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => $customerEmail,
            'customer_phone' => '0712 345 678',
            'address_line1' => '12 Waiyaki Way',
            'address_line2' => 'Apt 4B',
            'area' => 'Westlands',
            'city' => 'Nairobi',
            'postal_code' => '00100',
            'delivery_notes' => 'Call on arrival',
        ])->assertSessionHasNoErrors();

        return Order::query()->with('items')->sole();
    }

    public function test_placing_an_order_queues_the_customer_receipt_and_admin_alert(): void
    {
        $order = $this->placeOrder();

        Mail::assertQueued(OrderReceivedMail::class, function (OrderReceivedMail $mail) use ($order): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($order)
                && $mail->envelope()->subject === "Order {$order->order_number} received — pending payment";
        });

        Mail::assertQueued(NewOrderAdminAlert::class, function (NewOrderAdminAlert $mail) use ($order): bool {
            return $mail->hasTo('hello@vapecircuit.co.ke')
                && $mail->order->is($order)
                && $mail->envelope()->subject === "New order {$order->order_number} — awaiting payment";
        });

        Mail::assertQueuedCount(2);
    }

    public function test_admin_alert_uses_the_contact_email_configured_in_store_settings(): void
    {
        app(StoreSettings::class)->set('contact.email', 'orders@vapecircuit.co.ke');

        $order = $this->placeOrder();

        Mail::assertQueued(NewOrderAdminAlert::class, function (NewOrderAdminAlert $mail) use ($order): bool {
            return $mail->hasTo('orders@vapecircuit.co.ke')
                && $mail->order->is($order);
        });

        Mail::assertNotQueued(OrderReceivedMail::class, fn (OrderReceivedMail $mail): bool => $mail->hasTo('orders@vapecircuit.co.ke'));
    }

    public function test_admin_new_order_alert_fans_out_to_administrators_without_duplicates(): void
    {
        app(StoreSettings::class)->set('contact.email', 'hello@vapecircuit.co.ke');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('staff', 'web');

        $contactAdmin = User::factory()->create(['email' => 'Hello@VapeCircuit.co.ke']);
        $contactAdmin->assignRole('admin');

        $secondAdmin = User::factory()->create(['email' => 'ops@vapecircuit.co.ke']);
        $secondAdmin->assignRole('admin');

        $staff = User::factory()->create(['email' => 'packer@vapecircuit.co.ke']);
        $staff->assignRole('staff');

        $this->placeOrder();

        $recipients = Mail::queued(NewOrderAdminAlert::class)
            ->flatMap(fn (NewOrderAdminAlert $mail): array => array_column($mail->to, 'address'))
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['hello@vapecircuit.co.ke', 'ops@vapecircuit.co.ke'], $recipients);
        $this->assertNotContains($staff->email, $recipients);
        Mail::assertQueuedCount(3);
    }

    public function test_order_emails_use_configured_sender_and_reply_to(): void
    {
        $order = $this->placeOrder();

        config([
            'mail.reply_to.address' => 'support@vapecircuit.co.ke',
            'mail.reply_to.name' => 'Vape Circuit Support',
        ]);

        $mailer = (new MailManager($this->app))->mailer('array');
        $mailer->sendNow((new OrderReceivedMail($order, 'https://example.test/orders/VC-1'))->to('customer@example.com'));
        $mailer->sendNow((new NewOrderAdminAlert($order))->to('orders@example.com'));

        $messages = $mailer->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);

        foreach ($messages as $sent) {
            $email = $sent->getOriginalMessage();

            $this->assertSame(config('mail.from.address'), $email->getFrom()[0]->getAddress());
            $this->assertCount(1, $email->getReplyTo());
            $this->assertSame('support@vapecircuit.co.ke', $email->getReplyTo()[0]->getAddress());
            $this->assertSame('Vape Circuit Support', $email->getReplyTo()[0]->getName());
        }
    }

    public function test_customer_order_received_email_renders_order_details_and_signed_link(): void
    {
        $order = Order::factory()->create([
            'order_number' => 'VC-261222-ABC123',
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '+254712345678',
            'subtotal' => 5000,
            'delivery_fee' => 300,
            'total' => 5300,
            'delivery_notes' => 'Call on arrival',
            'delivery_address' => [
                'name' => 'Wanjiku Njoroge',
                'line1' => '12 Waiyaki Way',
                'line2' => 'Apt 4B',
                'area' => 'Westlands',
                'city' => 'Nairobi',
                'postal_code' => '00100',
                'formatted' => '12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya',
                'notes' => 'Call on arrival',
            ],
            'delivery_quote' => [
                'provider' => 'flat_rate',
                'provider_label' => 'Local flat-rate estimate',
                'eta_label' => '30–60 min',
            ],
            'stock_reserved_until' => now()->addMinutes(30),
        ]);

        $order->items()->create([
            'product_name' => 'Nebula Core Pod Kit',
            'variant_name' => 'Menthol 20mg',
            'sku' => 'VC-NEB-001',
            'unit_price' => 2500,
            'quantity' => 2,
            'line_total' => 5000,
            'snapshot' => [],
        ]);

        $url = URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(30),
            ['order' => $order->order_number],
            absolute: true,
        );

        $html = (new OrderReceivedMail($order->fresh('items'), $url))->render();

        $this->assertStringContainsString('Vape Circuit', $html);
        $this->assertStringContainsString('Wanjiku Njoroge', $html);
        $this->assertStringContainsString('VC-261222-ABC123', $html);
        $this->assertStringContainsString('awaiting payment', $html);
        $this->assertStringContainsString('Nebula Core Pod Kit', $html);
        $this->assertStringContainsString('Menthol 20mg', $html);
        $this->assertStringContainsString('VC-NEB-001', $html);
        $this->assertStringContainsString('KES 2,500', $html);
        $this->assertStringContainsString('KES 5,000', $html);
        $this->assertStringContainsString('KES 300', $html);
        $this->assertStringContainsString('KES 5,300', $html);
        $this->assertStringContainsString('12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya', $html);
        $this->assertStringContainsString('Call on arrival', $html);
        $this->assertStringContainsString('30–60 min', $html);
        $this->assertStringContainsString('orders/VC-261222-ABC123', $html);
        $this->assertStringContainsString('signature=', $html);
        $this->assertStringContainsString('Complete your payment online', $html);
        $this->assertStringContainsString('stays valid for 30 days', $html);
    }

    public function test_admin_new_order_alert_renders_customer_items_and_admin_link(): void
    {
        $order = Order::factory()->create([
            'order_number' => 'VC-261222-XYZ789',
            'customer_name' => 'Brian Kamau',
            'customer_email' => 'brian@example.com',
            'customer_phone' => '+254711223344',
            'subtotal' => 2500,
            'delivery_fee' => 300,
            'total' => 2800,
            'delivery_address' => [
                'formatted' => '12 Waiyaki Way, Westlands, Nairobi, Kenya',
                'notes' => 'Leave at reception',
            ],
            'delivery_quote' => [
                'provider_label' => 'Uber Direct live quote',
                'eta_label' => '25–35 min',
            ],
            'stock_reserved_until' => now()->addMinutes(30),
        ]);

        $order->items()->create([
            'product_name' => 'Nebula Core Pod Kit',
            'variant_name' => 'Menthol 20mg',
            'sku' => 'VC-NEB-002',
            'unit_price' => 2500,
            'quantity' => 1,
            'line_total' => 2500,
            'snapshot' => [],
        ]);

        $html = (new NewOrderAdminAlert($order->fresh('items')))->render();

        $this->assertStringContainsString('New order VC-261222-XYZ789', $html);
        $this->assertStringContainsString('Brian Kamau', $html);
        $this->assertStringContainsString('brian@example.com', $html);
        $this->assertStringContainsString('+254711223344', $html);
        $this->assertStringContainsString('12 Waiyaki Way, Westlands, Nairobi, Kenya', $html);
        $this->assertStringContainsString('Leave at reception', $html);
        $this->assertStringContainsString('25–35 min', $html);
        $this->assertStringContainsString('Nebula Core Pod Kit', $html);
        $this->assertStringContainsString('KES 2,500', $html);
        $this->assertStringContainsString('KES 2,800', $html);
        $this->assertStringContainsString('Open admin workspace', $html);
        $this->assertStringContainsString('/admin', $html);
    }
}
