<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Settings\StoreSettings;
use App\Support\Kes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class TrackingController extends Controller
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function index(Request $request): Response
    {
        $mode = $this->settings->trackingLookup();
        $orderNumber = trim((string) $request->query('order_number', ''));
        $lookup = trim((string) $request->query('lookup', ''));
        $error = null;
        $order = null;

        if ($orderNumber !== '' || $lookup !== '') {
            if ($orderNumber === '') {
                $error = 'Enter your order number.';
            } elseif ($lookup === '') {
                $error = $mode === 'phone'
                    ? 'Enter the phone number used at checkout.'
                    : 'Enter the email address used at checkout.';
            } else {
                $candidate = Order::query()
                    ->with(['items', 'statusHistory', 'latestPayment'])
                    ->whereRaw('upper(order_number) = ?', [strtoupper($orderNumber)])
                    ->first();

                if ($candidate === null || ! $this->matches($candidate, $lookup, $mode)) {
                    $error = 'We could not match those details to an order. Check the order number and contact details and try again.';
                } else {
                    $order = $candidate;
                }
            }
        }

        return Inertia::render('Track', [
            'mode' => $mode,
            'search' => [
                'order_number' => $orderNumber,
                'lookup' => $lookup,
            ],
            'error' => $error,
            'result' => $order !== null ? $this->resultPayload($order) : null,
        ]);
    }

    private function matches(Order $order, string $lookup, string $mode): bool
    {
        $emailMatches = strtolower($order->customer_email) === strtolower($lookup);
        $phoneMatches = OrderPlacementService::normalizePhone($order->customer_phone) === OrderPlacementService::normalizePhone($lookup);

        return match ($mode) {
            'email' => $emailMatches,
            'phone' => $phoneMatches,
            default => $emailMatches || $phoneMatches,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function resultPayload(Order $order): array
    {
        $quote = is_array($order->delivery_quote) ? $order->delivery_quote : [];
        $address = is_array($order->delivery_address) ? $order->delivery_address : [];
        $steps = $this->steps($order);

        return [
            'order_number' => $order->order_number,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'delivery_method' => $order->deliveryMethod(),
            'is_pickup' => $order->isPickup(),
            'payment_method_label' => $order->paymentMethodLabel(),
            'placed_at_label' => $order->placed_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            'total_label' => Kes::format($order->total),
            'items_count' => $order->items->sum('quantity'),
            'items' => $order->items->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'quantity' => (int) $item->quantity,
            ])->values()->all(),
            'destination' => $order->isPickup()
                ? ($quote['pickup'] ?? $address['store'] ?? null)
                : [
                    'line1' => $address['line1'] ?? null,
                    'area' => $address['area'] ?? null,
                    'city' => $address['city'] ?? null,
                    'formatted' => $address['formatted'] ?? null,
                ],
            'pickup' => $order->isPickup()
                ? ($quote['pickup'] ?? $address['store'] ?? null)
                : ($quote['pickup'] ?? $this->settings->pickup()),
            'eta_label' => $quote['eta_label'] ?? null,
            'courier_name' => $order->courier_name,
            'tracking_reference' => $order->tracking_reference,
            'dispatched_at_label' => $order->dispatched_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            'delivered_at_label' => $order->delivered_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            'delivered_to' => $order->delivered_to,
            'steps' => $steps,
            'history' => $order->statusHistory->map(fn (OrderStatusHistory $entry): array => [
                'label' => $entry->reasonLabel(),
                'note' => $entry->note,
                'created_at_label' => $entry->created_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            ])->values()->all(),
            'order_url' => URL::temporarySignedRoute(
                'orders.show',
                now()->addDays(max(1, (int) config('storefront.checkout.guest_link_days', 30))),
                ['order' => $order->order_number],
                absolute: true,
            ),
        ];
    }

    /**
     * @return list<array{key: string, label: string, description: string, state: string, at: ?string}>
     */
    private function steps(Order $order): array
    {
        $isPickup = $order->isPickup();
        $cancelled = in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED, Order::STATUS_REFUNDED], true);

        $definitions = [
            ['placed', 'Order placed', $order->placed_at],
            [$order->isCod() ? 'confirmed' : 'paid', $order->isCod() ? 'Confirmed' : 'Payment confirmed', $order->paid_at ?? $order->placed_at],
            ['processing', 'Preparing', $order->status === Order::STATUS_PROCESSING ? $order->updated_at : null],
            ['dispatched', $isPickup ? 'Ready for pickup' : 'Dispatched', $order->dispatched_at],
            ['delivered', $isPickup ? 'Collected' : 'Delivered', $order->delivered_at],
        ];

        $orderIndex = match ($order->status) {
            Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAYMENT_REVIEW, Order::STATUS_EXPIRED => 0,
            Order::STATUS_PAID => 1,
            Order::STATUS_PROCESSING => $order->isCod() ? 2 : 2,
            Order::STATUS_DISPATCHED => 3,
            Order::STATUS_DELIVERED => 4,
            default => 0,
        };

        return collect($definitions)->map(function (array $step, int $index) use ($orderIndex, $cancelled, $order): array {
            [$key, $label, $at] = $step;
            $state = 'upcoming';

            if (! $cancelled) {
                if ($index < $orderIndex) {
                    $state = 'complete';
                } elseif ($index === $orderIndex) {
                    $state = 'current';
                }
            }

            if ($key === 'confirmed' && $order->isCod() && $orderIndex >= 1) {
                $at = $at ?? $order->placed_at;
            }

            return [
                'key' => $key,
                'label' => $label,
                'description' => $cancelled && $index > 0 ? 'Stopped because this order was '.strtolower($order->statusLabel()).'.' : '',
                'state' => $state,
                'at' => $at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            ];
        })->values()->all();
    }
}
