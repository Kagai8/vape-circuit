<?php

namespace App\Services\Cart;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Kes;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function maxQuantity(): int
    {
        return max(1, (int) config('storefront.cart.max_quantity_per_line', 10));
    }

    public function add(Cart $cart, int $variantId, int $quantity): CartItem
    {
        $variant = ProductVariant::query()->with('product')->find($variantId);

        if ($variant === null || ! $this->isPurchasable($variant)) {
            throw ValidationException::withMessages([
                'cart' => 'That product option is no longer available.',
            ]);
        }

        if ((int) $variant->stock <= 0) {
            throw ValidationException::withMessages([
                'cart' => 'This item is out of stock.',
            ]);
        }

        $existing = $cart->items()->where('product_variant_id', $variant->id)->first();
        $desired = ($existing?->quantity ?? 0) + $quantity;

        $this->guardQuantity($variant, $desired, 'cart');

        if ($existing !== null) {
            $existing->update(['quantity' => $desired]);

            return $existing;
        }

        return $cart->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => $quantity,
        ]);
    }

    public function updateQuantity(Cart $cart, CartItem $item, int $quantity): CartItem
    {
        if ($item->cart_id !== $cart->id) {
            abort(404);
        }

        $variant = ProductVariant::query()->with('product')->find($item->product_variant_id);

        if ($variant === null || ! $this->isPurchasable($variant)) {
            throw ValidationException::withMessages([
                'quantity' => 'This item is no longer available. Remove it instead.',
            ]);
        }

        $this->guardQuantity($variant, $quantity, 'quantity');

        $item->update(['quantity' => $quantity]);

        return $item;
    }

    public function remove(Cart $cart, CartItem $item): void
    {
        if ($item->cart_id !== $cart->id) {
            abort(404);
        }

        $item->delete();
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(?Cart $cart): array
    {
        $cap = $this->maxQuantity();

        if ($cart === null) {
            return $this->emptySnapshot($cap);
        }

        $cart->loadMissing([
            'items.variant.product.images',
            'items.variant.product.category.parent',
        ]);

        $productIds = $cart->items
            ->map(fn (CartItem $item): ?int => $item->variant?->product_id)
            ->filter()
            ->unique()
            ->values();

        $visibleIds = $productIds->isEmpty()
            ? []
            : Product::query()->visible()->whereIn('id', $productIds)->pluck('id')->all();

        $lines = [];
        $subtotal = 0.0;
        $count = 0;

        foreach ($cart->items as $item) {
            $variant = $item->variant;
            $product = $variant?->product;

            if ($variant === null || $product === null) {
                continue;
            }

            $visible = in_array($product->id, $visibleIds, true);
            $issue = null;
            $issueMessage = null;

            if (! $variant->is_active || ! $visible) {
                $issue = 'unavailable';
                $issueMessage = 'This item is no longer available. Remove it to continue.';
            } elseif ((int) $variant->stock <= 0) {
                $issue = 'out_of_stock';
                $issueMessage = 'This item is out of stock. Remove it or check back soon.';
            } elseif ((int) $item->quantity > (int) $variant->stock) {
                $issue = 'insufficient_stock';
                $issueMessage = 'Only '.$variant->stock.' left in stock — lower the quantity to continue.';
            } elseif ((int) $item->quantity > $cap) {
                $issue = 'quantity_limit';
                $issueMessage = 'Limit of '.$cap.' per order — lower the quantity to continue.';
            }

            $unitPrice = (float) $variant->price;
            $lineTotal = round($unitPrice * $item->quantity, 2);
            $subtotal += $lineTotal;
            $count += (int) $item->quantity;

            $lines[] = [
                'id' => $item->id,
                'variant_id' => $variant->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_url' => $product->urlPath(),
                'variant_name' => $variant->name,
                'sku' => $variant->sku,
                'image' => $product->images->first()?->payload(),
                'unit_price' => $unitPrice,
                'unit_price_label' => Kes::format($unitPrice),
                'compare_at_price' => $variant->compare_at_price !== null ? (float) $variant->compare_at_price : null,
                'quantity' => (int) $item->quantity,
                'line_total' => $lineTotal,
                'line_total_label' => Kes::format($lineTotal),
                'stock' => (int) $variant->stock,
                'max_quantity' => max(0, min((int) $variant->stock, $cap)),
                'available' => $issue === null,
                'issue' => $issue,
                'issue_message' => $issueMessage,
            ];
        }

        $subtotal = round($subtotal, 2);

        return [
            'items' => $lines,
            'count' => $count,
            'item_count' => $count,
            'line_count' => count($lines),
            'subtotal' => $subtotal,
            'subtotal_label' => Kes::format($subtotal),
            'currency' => 'KES',
            'max_quantity' => $cap,
            'has_issues' => collect($lines)->contains(fn (array $line): bool => $line['issue'] !== null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySnapshot(int $cap): array
    {
        return [
            'items' => [],
            'count' => 0,
            'item_count' => 0,
            'line_count' => 0,
            'subtotal' => 0.0,
            'subtotal_label' => Kes::format(0),
            'currency' => 'KES',
            'max_quantity' => $cap,
            'has_issues' => false,
        ];
    }

    private function isPurchasable(ProductVariant $variant): bool
    {
        if (! $variant->is_active) {
            return false;
        }

        return Product::query()->visible()->whereKey($variant->product_id)->exists();
    }

    private function guardQuantity(ProductVariant $variant, int $quantity, string $errorKey): void
    {
        $stock = (int) $variant->stock;
        $cap = $this->maxQuantity();

        if ($quantity < 1) {
            throw ValidationException::withMessages([
                $errorKey => 'Quantity must be at least 1.',
            ]);
        }

        if ($quantity > $stock) {
            throw ValidationException::withMessages([
                $errorKey => $stock <= 0 ? 'This item is out of stock.' : "Only {$stock} left in stock.",
            ]);
        }

        if ($quantity > $cap) {
            throw ValidationException::withMessages([
                $errorKey => "You can order up to {$cap} of this item at a time.",
            ]);
        }
    }
}
