<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Support\Kes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

class AccountController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $defaultAddress = $user->addresses()
            ->orderByDesc('is_default')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        return Inertia::render('account/index', [
            'justVerified' => $request->boolean('verified'),
            'passkeys' => fn () => $user->passkeys()
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (Passkey $passkey) => [
                    'id' => (string) $passkey->id,
                    'name' => $passkey->name,
                    'created_at' => $passkey->created_at?->toIso8601String(),
                    'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'ordersCount' => $user->orders()->count(),
            'addressesCount' => $user->addresses()->count(),
            'defaultAddress' => $defaultAddress instanceof Address
                ? $defaultAddress->toPayload()
                : null,
            'recentOrders' => $user->orders()
                ->orderByDesc('placed_at')
                ->orderByDesc('id')
                ->limit(3)
                ->get()
                ->map(fn (Order $order): array => [
                    'order_number' => $order->order_number,
                    'url' => route('account.orders.show', ['order' => $order->order_number]),
                    'status' => $order->status,
                    'status_label' => $order->statusLabel(),
                    'total_label' => Kes::format($order->total),
                    'placed_at_label' => $order->placed_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                ])
                ->values()
                ->all(),
        ]);
    }
}
