<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\Audit\AuditLogger;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductBulkController extends Controller
{
    public function edit(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'stock' => (string) $request->query('stock', ''),
        ];

        if (! in_array($filters['stock'], ['', 'low', 'out'], true)) {
            $filters['stock'] = '';
        }

        $variants = ProductVariant::query()
            ->with('product:id,name,slug,status')
            ->when($filters['q'] !== '', function ($query) use ($filters): void {
                $q = $filters['q'];
                $query->where(function ($inner) use ($q): void {
                    $inner->where('sku', 'ilike', "%{$q}%")
                        ->orWhere('name', 'ilike', "%{$q}%")
                        ->orWhereHas('product', fn ($product) => $product->where('name', 'ilike', "%{$q}%"));
                });
            })
            ->when($filters['stock'] === 'low', fn ($query) => $query->where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold'))
            ->when($filters['stock'] === 'out', fn ($query) => $query->where('is_active', true)->where('stock', '<=', 0))
            ->orderBy('product_id')
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString();

        $reserved = $this->reservedByVariant($variants->getCollection()->pluck('id')->all());

        $variants->through(fn (ProductVariant $variant): array => [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'product_name' => $variant->product?->name ?? 'Deleted product',
            'product_url' => $variant->product ? route('admin.products.edit', ['product' => $variant->product_id]) : null,
            'variant_name' => $variant->name,
            'is_active' => (bool) $variant->is_active,
            'price' => (float) $variant->price,
            'stock' => (int) $variant->stock,
            'reserved' => (int) ($reserved[$variant->id] ?? 0),
            'low_stock_threshold' => (int) ($variant->low_stock_threshold ?? 5),
            'is_low' => $variant->isLowStock() && (int) $variant->stock > 0,
            'is_out' => (bool) $variant->is_active && (int) $variant->stock <= 0,
        ]);

        $counts = [
            'low' => ProductVariant::query()->where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold')->count(),
            'out' => ProductVariant::query()->where('is_active', true)->where('stock', '<=', 0)->count(),
        ];

        return Inertia::render('admin/products/bulk', [
            'variants' => $variants,
            'filters' => $filters,
            'counts' => $counts,
            'update_url' => route('admin.products.bulk.update'),
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'variants' => ['required', 'array', 'min:1', 'max:100'],
            'variants.*.id' => ['required', 'integer', 'distinct', Rule::exists('product_variants', 'id')],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $changes = [];

        DB::transaction(function () use ($validated, $request, &$changes): void {
            $ids = collect($validated['variants'])->pluck('id')->all();
            $locked = ProductVariant::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            foreach ($validated['variants'] as $row) {
                $variant = $locked->get((int) $row['id']);

                if ($variant === null) {
                    continue;
                }

                $newPrice = round((float) $row['price'], 2);
                $newStock = (int) $row['stock'];
                $newThreshold = array_key_exists('low_stock_threshold', $row) && $row['low_stock_threshold'] !== null
                    ? (int) $row['low_stock_threshold']
                    : (int) ($variant->low_stock_threshold ?? 5);

                $oldPrice = (float) $variant->price;
                $oldStock = (int) $variant->stock;
                $oldThreshold = (int) ($variant->low_stock_threshold ?? 5);

                if ($oldPrice === $newPrice && $oldStock === $newStock && $oldThreshold === $newThreshold) {
                    continue;
                }

                $variant->price = $newPrice;
                $variant->stock = $newStock;
                $variant->low_stock_threshold = $newThreshold;
                $variant->save();

                if ($oldStock !== $newStock) {
                    StockMovement::record(
                        $variant,
                        $newStock - $oldStock,
                        'bulk_update',
                        $request->user()?->id,
                        'Bulk product edit',
                    );
                }

                $changes[] = [
                    'sku' => $variant->sku,
                    'price' => ['from' => $oldPrice, 'to' => $newPrice],
                    'stock' => ['from' => $oldStock, 'to' => $newStock],
                    'low_stock_threshold' => ['from' => $oldThreshold, 'to' => $newThreshold],
                ];
            }
        });

        if ($changes === []) {
            return back()->with('info', 'No variant changes to save.');
        }

        $audit->record(
            $request,
            'products.bulk_updated',
            'Bulk updated '.count($changes).' variant'.(count($changes) === 1 ? '' : 's'),
            null,
            ['variants' => $changes],
        );

        return back()->with('success', 'Updated '.count($changes).' variant'.(count($changes) === 1 ? '' : 's').' (price, stock or reorder threshold).');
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
