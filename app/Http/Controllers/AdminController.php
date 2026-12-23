<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\System\SystemHealth;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function __invoke(Request $request, SystemHealth $health): Response
    {
        /** @var User $user */
        $user = $request->user();

        $lowStockCount = ProductVariant::query()
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'low_stock_threshold')
            ->count();

        $outOfStockCount = ProductVariant::query()
            ->where('is_active', true)
            ->where('stock', '<=', 0)
            ->count();

        $lowStockVariants = ProductVariant::query()
            ->where('is_active', true)
            ->whereColumn('stock', '<=', 'low_stock_threshold')
            ->with('product:id,name,slug')
            ->orderBy('stock')
            ->orderBy('id')
            ->limit(12)
            ->get();

        $reserved = $this->reservedByVariant($lowStockVariants->pluck('id')->all());

        return Inertia::render('admin/index', [
            'access' => [
                'roles' => $user->getRoleNames()->values()->all(),
                'permissions' => $user->getAllPermissions()->pluck('name')->sort()->values()->all(),
            ],
            'health' => $health->report(),
            'test_email_url' => route('admin.setup.test-email'),
            'inventory' => [
                'low_count' => $lowStockCount,
                'out_count' => $outOfStockCount,
                'bulk_url' => route('admin.products.bulk.edit'),
                'variants' => $lowStockVariants->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'product_name' => $variant->product?->name ?? 'Deleted product',
                    'variant_name' => $variant->name,
                    'stock' => (int) $variant->stock,
                    'reserved' => (int) ($reserved[$variant->id] ?? 0),
                    'threshold' => (int) ($variant->low_stock_threshold ?? 5),
                    'is_out' => (int) $variant->stock <= 0,
                    'edit_url' => $variant->product ? route('admin.products.edit', ['product' => $variant->product_id]) : null,
                ])->values()->all(),
            ],
            'links' => [
                'customers' => route('admin.customers.index'),
                'orders_queue' => route('admin.orders.index', ['queue' => 'to_pack']),
                'manual_order' => route('admin.orders.create'),
                'operations' => route('admin.operations.index'),
                'activity' => route('admin.activity.index'),
                'link_checker' => route('admin.content.links.index'),
            ],
        ]);
    }

    /**
     * @param  array<int, int>  $variantIds
     * @return array<int, int>
     */
    private function reservedByVariant(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        return OrderItem::query()
            ->whereIn('product_variant_id', $variantIds)
            ->whereHas('order', function ($query): void {
                $query->whereIn('status', [Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAYMENT_REVIEW])
                    ->whereNull('stock_released_at')
                    ->where(function ($inner): void {
                        $inner->whereNull('stock_reserved_until')
                            ->orWhere('stock_reserved_until', '>', now());
                    });
            })
            ->selectRaw('product_variant_id, sum(quantity) as qty')
            ->groupBy('product_variant_id')
            ->pluck('qty', 'product_variant_id')
            ->mapWithKeys(fn ($qty, $id): array => [(int) $id => (int) $qty])
            ->all();
    }
}
