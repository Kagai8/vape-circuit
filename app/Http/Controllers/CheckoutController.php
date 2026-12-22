<?php

namespace App\Http\Controllers;

use App\Mail\NewOrderAdminAlert;
use App\Mail\OrderReceivedMail;
use App\Models\Order;
use App\Services\Cart\CartManager;
use App\Services\Cart\CartService;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Delivery\DeliveryQuoteException;
use App\Services\Delivery\DeliveryQuoteRequest;
use App\Services\Delivery\DeliveryQuoteService;
use App\Services\Settings\StoreSettings;
use App\Support\Kes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartManager $carts,
        private readonly CartService $cartService,
        private readonly DeliveryQuoteService $delivery,
        private readonly OrderPlacementService $placement,
        private readonly StoreSettings $settings,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $cart = $this->carts->current($request);
        $snapshot = $this->cartService->snapshot($cart);

        if ($cart === null || $snapshot['item_count'] === 0) {
            return redirect()->route('cart.index')->with('info', 'Your cart is empty — add something first.');
        }

        if ($snapshot['has_issues']) {
            return redirect()->route('cart.index')->with('error', 'Some items in your cart need attention before checkout.');
        }

        $user = $request->user();
        $savedAddress = $user?->addresses()
            ->orderByDesc('is_default')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        return Inertia::render('Checkout', [
            'cart' => $snapshot,
            'defaults' => [
                'customer_name' => $savedAddress !== null ? $savedAddress->name : ($user?->name ?? ''),
                'customer_email' => $user?->email ?? '',
                'customer_phone' => $savedAddress?->phone ?? '',
                'address_line1' => $savedAddress?->address_line1 ?? '',
                'address_line2' => $savedAddress?->address_line2 ?? '',
                'area' => $savedAddress?->area ?? '',
                'city' => $savedAddress?->city ?? 'Nairobi',
                'postal_code' => $savedAddress?->postal_code ?? '',
                'delivery_notes' => $savedAddress?->delivery_notes ?? '',
                'has_saved_address' => $savedAddress !== null,
            ],
            'idempotency_key' => (string) Str::uuid(),
            'reservation_minutes' => max(1, (int) config('storefront.checkout.reservation_minutes', 30)),
        ]);
    }

    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'address_line1' => ['required', 'string', 'min:3', 'max:160'],
            'address_line2' => ['nullable', 'string', 'max:160'],
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12', 'regex:/^[0-9]{5}$/'],
        ], [
            'postal_code.regex' => 'Postal code should be 5 digits, e.g. 00100.',
        ]);

        $cart = $this->carts->current($request);
        $snapshot = $this->cartService->snapshot($cart);

        if ($cart === null || $snapshot['item_count'] === 0) {
            return response()->json(['message' => 'Your cart is empty.'], 422);
        }

        if ($snapshot['has_issues']) {
            return response()->json(['message' => 'Some items in your cart need attention before checkout.'], 422);
        }

        try {
            $quote = $this->delivery->quote($this->quoteRequest($validated));
        } catch (DeliveryQuoteException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        $subtotal = (float) $snapshot['subtotal'];
        $fee = round($quote->fee, 2);
        $total = round($subtotal + $fee, 2);

        return response()->json([
            'quote' => $quote->toArray(),
            'totals' => [
                'subtotal' => $subtotal,
                'subtotal_label' => Kes::format($subtotal),
                'delivery_fee' => $fee,
                'delivery_fee_label' => Kes::format($fee),
                'total' => $total,
                'total_label' => Kes::format($total),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $phone = $request->input('customer_phone');

        if (is_string($phone) || is_int($phone)) {
            $request->merge([
                'customer_phone' => (string) preg_replace('/[\s\-()]+/', '', trim((string) $phone)),
            ]);
        }

        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:64'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'string', 'email', 'max:190'],
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^(?:\+?254|0)?[17]\d{8}$/'],
            'address_line1' => ['required', 'string', 'min:3', 'max:160'],
            'address_line2' => ['nullable', 'string', 'max:160'],
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12', 'regex:/^[0-9]{5}$/'],
            'delivery_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'customer_phone.regex' => 'Enter a valid Kenyan mobile number, e.g. 0712 345 678 or +254712345678.',
            'postal_code.regex' => 'Postal code should be 5 digits, e.g. 00100.',
        ]);

        // Replaying the same submission (double click, retry) returns the
        // original order instead of creating a second one.
        $existing = Order::query()->where('idempotency_key', $validated['idempotency_key'])->first();

        if ($existing !== null) {
            return redirect()->to($this->confirmationUrl($existing));
        }

        $cart = $this->carts->current($request);
        $snapshot = $this->cartService->snapshot($cart);

        if ($cart === null || $snapshot['item_count'] === 0) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }

        if ($snapshot['has_issues']) {
            $issue = collect($snapshot['items'])->first(
                fn (array $line): bool => $line['issue'] !== null,
            );

            throw ValidationException::withMessages([
                'cart' => $issue['issue_message']
                    ?? 'Some items in your cart need attention. Please review your cart before checking out.',
            ]);
        }

        try {
            // Always price delivery server-side; client totals are never trusted.
            $quote = $this->delivery->quote($this->quoteRequest($validated));
        } catch (DeliveryQuoteException $exception) {
            throw ValidationException::withMessages(['delivery' => $exception->getMessage()]);
        }

        $order = $this->placement->place(
            $cart,
            [
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'],
                'customer_phone' => $validated['customer_phone'],
                'delivery_notes' => $validated['delivery_notes'] ?? null,
            ],
            $this->quoteRequest($validated),
            $quote,
            $request->user(),
            $validated['idempotency_key'],
        );

        $confirmationUrl = $this->confirmationUrl($order);
        $adminEmail = $this->settings->contact()['email'];

        Mail::to($order->customer_email)->queue(new OrderReceivedMail($order, $confirmationUrl));

        if ($adminEmail !== '') {
            Mail::to($adminEmail)->queue(new NewOrderAdminAlert($order));
        }

        $isOwner = $request->user() !== null
            && (int) $order->user_id === (int) $request->user()->id;

        return redirect()->to(
            $isOwner
                ? route('orders.show', ['order' => $order->order_number])
                : $confirmationUrl,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function quoteRequest(array $data): DeliveryQuoteRequest
    {
        return new DeliveryQuoteRequest(
            line1: (string) $data['address_line1'],
            line2: $data['address_line2'] ?? null,
            area: $data['area'] ?? null,
            city: (string) $data['city'],
            postalCode: $data['postal_code'] ?? null,
        );
    }

    private function confirmationUrl(Order $order): string
    {
        $days = max(1, (int) config('storefront.checkout.guest_link_days', 30));

        return URL::temporarySignedRoute(
            'orders.show',
            now()->addDays($days),
            ['order' => $order->order_number],
            absolute: true,
        );
    }
}
