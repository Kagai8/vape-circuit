<?php

namespace Tests\Support;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Settings\StoreSettings;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait InteractsWithPayments
{
    private int $paymentSkuCounter = 0;

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeVariant(array $overrides = []): ProductVariant
    {
        $product = Product::factory()->withoutDefaultVariant()->create();
        $this->paymentSkuCounter++;

        return $product->variants()->create(array_merge([
            'name' => 'Menthol 20mg',
            'sku' => 'VC-PAY-'.$this->paymentSkuCounter,
            'price' => 2500,
            'compare_at_price' => null,
            'stock' => 5,
            'is_active' => true,
            'option_signature' => '',
            'position' => 0,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function placeOrder(ProductVariant $variant, int $quantity = 2, array $overrides = []): Order
    {
        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => $quantity])
            ->assertSessionHasNoErrors();

        $this->post('/checkout', array_merge([
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '0712 345 678',
            'address_line1' => '12 Waiyaki Way',
            'address_line2' => 'Apt 4B',
            'area' => 'Westlands',
            'city' => 'Nairobi',
            'postal_code' => '00100',
            'delivery_notes' => 'Call on arrival',
        ], $overrides))->assertSessionHasNoErrors();

        return Order::query()->with('items')->latest('id')->firstOrFail();
    }

    protected function configurePaystack(
        string $secret = 'sk_test_vc_1234567890',
        string $public = 'pk_test_vc_1234567890',
    ): void {
        $settings = app(StoreSettings::class);
        $settings->set('payments.provider', 'paystack');
        $settings->set('payments.paystack.public_key', $public);
        $settings->setSecret('payments.paystack.secret_key', $secret);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function paystackWebhookPayload(array $overrides = []): array
    {
        $data = array_merge([
            'id' => 900001,
            'status' => 'success',
            'reference' => 'PAY-UNKNOWN',
            'amount' => 530000,
            'currency' => 'KES',
            'channel' => 'card',
            'paid_at' => now()->toIso8601String(),
            'gateway_response' => 'Successful',
            'metadata' => [],
        ], $overrides['data'] ?? []);

        unset($overrides['data']);

        return array_merge([
            'event' => 'charge.success',
            'data' => $data,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function sendPaystackWebhook(array $payload, string $secret = 'sk_test_vc_1234567890'): TestResponse
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/payments/webhook/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $raw, $secret),
        ], $raw);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function paystackVerifyData(Payment $payment, array $overrides = []): array
    {
        $payment->loadMissing('order');

        return array_merge([
            'id' => 123456789,
            'status' => 'success',
            'reference' => $payment->reference,
            'amount' => Payment::toMinorUnits($payment->amount),
            'currency' => 'KES',
            'channel' => 'card',
            'paid_at' => now()->toIso8601String(),
            'gateway_response' => 'Successful',
            'metadata' => ['order_number' => $payment->order->order_number],
        ], $overrides);
    }
}
