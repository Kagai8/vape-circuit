<?php

namespace App\Services\Cart;

use App\Models\Cart;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CartManager
{
    public const SESSION_KEY = 'cart_token';

    public function current(Request $request, bool $create = false): ?Cart
    {
        $user = $request->user();

        if ($user instanceof User) {
            $cart = Cart::query()->where('user_id', $user->id)->first();

            if ($cart === null && $create) {
                $cart = Cart::query()->create(['user_id' => $user->id]);
            }

            return $cart;
        }

        if (! $request->hasSession()) {
            return null;
        }

        $token = $request->session()->get(self::SESSION_KEY);

        if (is_string($token) && $token !== '') {
            $cart = Cart::query()->where('guest_token', $token)->first();

            if ($cart !== null) {
                return $cart;
            }

            if (! $create) {
                $request->session()->forget(self::SESSION_KEY);

                return null;
            }
        }

        if (! $create) {
            return null;
        }

        $cart = Cart::query()->create(['guest_token' => (string) Str::uuid()]);
        $request->session()->put(self::SESSION_KEY, $cart->guest_token);

        return $cart;
    }

    public function countForRequest(Request $request): int
    {
        if (! $request->hasSession()) {
            return 0;
        }

        $cart = $this->current($request);

        if ($cart === null) {
            return 0;
        }

        return (int) $cart->items()->sum('quantity');
    }

    public function mergeGuestCartIntoUser(Request $request, User $user): ?Cart
    {
        if (! $request->hasSession()) {
            return null;
        }

        $token = $request->session()->pull(self::SESSION_KEY);

        if (! is_string($token) || $token === '') {
            return null;
        }

        $guestCart = Cart::query()->where('guest_token', $token)->first();

        if ($guestCart === null) {
            return null;
        }

        $userCart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
        $ownedByUser = $userCart->id === $guestCart->id;
        $items = $guestCart->items()->with('variant.product')->get();
        $cap = (int) config('storefront.cart.max_quantity_per_line', 10);

        foreach ($items as $item) {
            $variant = $item->variant;

            if ($variant === null || ! $variant->is_active || (int) $variant->stock <= 0) {
                continue;
            }

            $visible = Product::query()->visible()->whereKey($variant->product_id)->exists();

            if (! $visible) {
                continue;
            }

            $limit = max(0, min((int) $variant->stock, $cap));

            if ($limit <= 0) {
                continue;
            }

            $existing = $userCart->items()->where('product_variant_id', $variant->id)->first();
            $combined = max(1, min(($existing?->quantity ?? 0) + $item->quantity, $limit));

            if ($existing !== null) {
                $existing->update(['quantity' => $combined]);
            } else {
                $userCart->items()->create([
                    'product_variant_id' => $variant->id,
                    'quantity' => $combined,
                ]);
            }
        }

        if (! $ownedByUser) {
            $guestCart->delete();
        }

        return $userCart;
    }
}
