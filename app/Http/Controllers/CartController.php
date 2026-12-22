<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Services\Cart\CartManager;
use App\Services\Cart\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CartController extends Controller
{
    public function __construct(
        private readonly CartManager $carts,
        private readonly CartService $service,
    ) {}

    public function index(Request $request): Response
    {
        $cart = $this->carts->current($request);

        return Inertia::render('Cart', [
            'cart' => $this->service->snapshot($cart),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $max = $this->service->maxQuantity();

        $validated = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
        ], [
            'quantity.max' => "You can order up to {$max} of this item at a time.",
        ]);

        $cart = $this->carts->current($request, true);
        $this->service->add($cart, (int) $validated['variant_id'], (int) $validated['quantity']);

        return back()->with('success', 'Added to cart.');
    }

    public function update(Request $request, CartItem $cartItem): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.$this->service->maxQuantity()],
        ]);

        $cart = $this->carts->current($request);
        abort_if($cart === null, 404);

        $this->service->updateQuantity($cart, $cartItem, (int) $validated['quantity']);

        return back()->with('success', 'Cart updated.');
    }

    public function destroy(Request $request, CartItem $cartItem): RedirectResponse
    {
        $cart = $this->carts->current($request);
        abort_if($cart === null, 404);

        $this->service->remove($cart, $cartItem);

        return back()->with('success', 'Removed from cart.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $cart = $this->carts->current($request);

        if ($cart !== null) {
            $this->service->clear($cart);
        }

        return back()->with('success', 'Cart cleared.');
    }
}
