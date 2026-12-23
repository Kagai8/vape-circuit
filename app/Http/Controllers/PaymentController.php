<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Services\Payments\FakePaymentGateway;
use App\Services\Payments\InvalidWebhookSignatureException;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentOutcome;
use App\Services\Payments\PaymentService;
use App\Support\Kes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function pay(Request $request, Order $order): \Symfony\Component\HttpFoundation\Response
    {
        if (! $this->canAccessOrder($request, $order)) {
            abort(403);
        }

        try {
            $payment = $this->payments->beginPayment($order, $order->payment_method);
        } catch (ValidationException $exception) {
            return $this->returnToOrder($order, $request, null, [
                'error' => collect($exception->errors())->flatten()->first() ?? 'Online payment is not available for this order.',
            ]);
        } catch (PaymentGatewayException $exception) {
            return $this->returnToOrder($order, $request, null, [
                'error' => $exception->getMessage(),
            ]);
        }

        if ($payment->authorization_url === null) {
            return $this->returnToOrder($order, $request, null, [
                'error' => 'The payment provider did not return a checkout page. Please try again.',
            ]);
        }

        return Inertia::location($payment->authorization_url);
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(array_key_exists($provider, config('payments.providers', [])), 404);

        $reference = (string) $request->query('reference', $request->query('trxref', ''));

        $payment = $reference !== ''
            ? Payment::query()->where('provider', $provider)->where('reference', $reference)->first()
            : null;

        if ($payment === null) {
            return redirect()->route('home')->with('error', 'We could not match that payment return to an order.');
        }

        $order = $payment->order;

        if ($order === null) {
            return redirect()->route('home')->with('error', 'We could not match that payment return to an order.');
        }

        try {
            $gateway = $this->gateways->for($provider);
            $result = $gateway->verify($reference);
        } catch (PaymentGatewayException) {
            return $this->returnToOrder($order, $request, 'verifying');
        }

        $outcome = $this->payments->handleResult($payment, $result, OrderStatusHistory::SOURCE_CALLBACK);
        $order->refresh();

        return $this->returnToOrder($order, $request, $this->returnState($outcome, $order));
    }

    public function webhook(Request $request, string $provider): JsonResponse
    {
        abort_unless(array_key_exists($provider, config('payments.providers', [])), 404);

        try {
            $gateway = $this->gateways->for($provider);
            $webhook = $gateway->webhook($request);
        } catch (InvalidWebhookSignatureException) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], 400);
        }

        $eventId = Str::limit($webhook->eventId, 120, '');

        $existing = PaymentWebhookEvent::query()
            ->where('provider', $provider)
            ->where('event_id', $eventId)
            ->first();

        if ($existing !== null && $existing->status !== PaymentWebhookEvent::STATUS_FAILED) {
            return response()->json([
                'status' => 'duplicate',
                'event_status' => $existing->status,
            ]);
        }

        if ($existing !== null) {
            $existing->forceFill([
                'status' => PaymentWebhookEvent::STATUS_RECEIVED,
                'note' => null,
                'processed_at' => null,
            ])->save();
            $event = $existing;
        } else {
            $event = PaymentWebhookEvent::query()->create([
                'provider' => $provider,
                'event_id' => $eventId,
                'event_type' => Str::limit($webhook->type, 80, '') ?: null,
                'reference' => $webhook->reference !== null ? Str::limit($webhook->reference, 80, '') : null,
                'payload' => $webhook->raw,
                'status' => PaymentWebhookEvent::STATUS_RECEIVED,
                'received_at' => now(),
            ]);
        }

        try {
            $outcome = $this->payments->handleWebhookEvent($event, $webhook);
        } catch (Throwable $exception) {
            report($exception);

            $event->forceFill([
                'status' => PaymentWebhookEvent::STATUS_FAILED,
                'note' => Str::limit($exception->getMessage(), 180, ''),
                'processed_at' => null,
            ])->save();

            return response()->json(['message' => 'Webhook could not be processed.'], 500);
        }

        return response()->json([
            'status' => $event->fresh()->status,
            'outcome' => $outcome->status,
        ]);
    }

    public function fakeCheckout(string $reference): Response|RedirectResponse
    {
        abort_if(app()->isProduction(), 404);

        $payment = Payment::query()->where('provider', 'fake')->where('reference', $reference)->first();

        abort_if($payment === null || $payment->order === null, 404);

        $gateway = $this->gateways->for('fake');

        if (! $gateway instanceof FakePaymentGateway || $gateway->state($reference) === null) {
            return $this->returnToOrder($payment->order, request(), 'verifying', [
                'error' => 'This fake payment session has expired. Go back to your order and start payment again.',
            ]);
        }

        $state = $gateway->state($reference) ?? [];
        $order = $payment->order;

        return Inertia::render('Payments/FakeCheckout', [
            'reference' => $reference,
            'amount_label' => Kes::format((float) $payment->amount),
            'currency' => $payment->currency,
            'email' => $state['email'] ?? $order->customer_email,
            'customer_name' => $state['customer_name'] ?? $order->customer_name,
            'order_number' => $order->order_number,
            'order_url' => $this->orderUrl($order, request()),
            'payment_status' => $payment->status,
            'submit_url' => route('payments.fake.checkout.submit', ['reference' => $reference]),
        ]);
    }

    public function fakeCheckoutSubmit(Request $request, string $reference): RedirectResponse
    {
        abort_if(app()->isProduction(), 404);

        $validated = $request->validate([
            'outcome' => ['required', 'string', 'in:success,failed,cancelled'],
        ]);

        $payment = Payment::query()->where('provider', 'fake')->where('reference', $reference)->first();

        abort_if($payment === null || $payment->order === null, 404);

        $gateway = $this->gateways->for('fake');

        if (! $gateway instanceof FakePaymentGateway || $gateway->state($reference) === null) {
            return $this->returnToOrder($payment->order, $request, 'verifying', [
                'error' => 'This fake payment session has expired. Go back to your order and start payment again.',
            ]);
        }

        $gateway->simulate($reference, $validated['outcome']);

        return redirect()->route('payments.callback', [
            'provider' => 'fake',
            'reference' => $reference,
            'trxref' => $reference,
        ]);
    }

    private function returnState(PaymentOutcome $outcome, Order $order): string
    {
        return match ($outcome->status) {
            PaymentOutcome::PAID, PaymentOutcome::PAID_LATE, PaymentOutcome::PAID_DUPLICATE => 'success',
            PaymentOutcome::PENDING => 'pending',
            PaymentOutcome::FAILED => 'failed',
            PaymentOutcome::REVIEW => $order->status === Order::STATUS_PAID ? 'success' : 'review',
            default => match ($order->status) {
                Order::STATUS_PAID, Order::STATUS_REFUNDED => 'success',
                Order::STATUS_PAYMENT_REVIEW => 'review',
                Order::STATUS_CANCELLED, Order::STATUS_EXPIRED => 'failed',
                default => 'pending',
            },
        };
    }

    private function canAccessOrder(Request $request, Order $order): bool
    {
        $user = $request->user();

        if ($user !== null && $order->user_id !== null && (int) $order->user_id === (int) $user->id) {
            return true;
        }

        return $request->hasValidSignature();
    }

    /**
     * @param  array<string, mixed>  $flash
     */
    private function returnToOrder(Order $order, Request $request, ?string $paymentState, array $flash = []): RedirectResponse
    {
        $query = $paymentState !== null ? ['payment' => $paymentState] : [];

        $redirect = redirect()->to($this->orderUrl($order, $request, $query));

        foreach ($flash as $key => $value) {
            $redirect->with($key, $value);
        }

        return $redirect;
    }

    /**
     * @param  array<string, string>  $query
     */
    private function orderUrl(Order $order, ?Request $request = null, array $query = []): string
    {
        $user = $request?->user();
        $isOwner = $user !== null
            && $order->user_id !== null
            && (int) $order->user_id === (int) $user->id;

        $params = ['order' => $order->order_number, ...$query];

        if ($isOwner) {
            return route('orders.show', $params);
        }

        return URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(max(1, (int) config('storefront.checkout.guest_link_days', 30))),
            $params,
            absolute: true,
        );
    }
}
