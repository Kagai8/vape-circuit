<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Support\Kes;
use App\Support\TablePagination;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StockController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
        ];

        $query = ProductVariant::query()
            ->with(['product:id,name,slug', 'product.images'])
            ->whereHas('product');

        if ($filters['q'] !== '') {
            $needle = '%'.$filters['q'].'%';
            $query->where(function ($inner) use ($needle): void {
                $inner->where('sku', 'ilike', $needle)
                    ->orWhere('name', 'ilike', $needle)
                    ->orWhereHas('product', fn ($product) => $product->where('name', 'ilike', $needle));
            });
        }

        $state = in_array($filters['state'], ['out', 'low', 'in', 'inactive'], true) ? $filters['state'] : '';
        $filters['state'] = $state;

        if ($state === 'out') {
            $query->where('is_active', true)->where('stock', '<=', 0);
        } elseif ($state === 'low') {
            $query->where('is_active', true)->where('stock', '>', 0)
                ->whereColumn('stock', '<=', 'low_stock_threshold');
        } elseif ($state === 'in') {
            $query->where('is_active', true)->whereColumn('stock', '>', 'low_stock_threshold');
        } elseif ($state === 'inactive') {
            $query->where('is_active', false);
        }

        $variants = $query
            ->orderByRaw('case when is_active = true and stock <= 0 then 0 when is_active = true and stock <= low_stock_threshold then 1 else 2 end')
            ->orderBy('product_id')
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'product_name' => $variant->product?->name ?? 'Product',
                'product_url' => $variant->product ? route('admin.products.edit', ['product' => $variant->product->slug]) : null,
                'name' => $variant->name ?? 'Standard',
                'sku' => $variant->sku,
                'price_label' => Kes::format((float) $variant->price),
                'stock' => (int) $variant->stock,
                'low_stock_threshold' => (int) $variant->low_stock_threshold,
                'is_active' => (bool) $variant->is_active,
                'state' => ! $variant->is_active
                    ? 'inactive'
                    : ($variant->stock <= 0 ? 'out' : ($variant->stock <= $variant->low_stock_threshold ? 'low' : 'in')),
                'adjust_url' => route('admin.variants.stock.adjust', ['variant' => $variant->id]),
            ]);

        $all = ProductVariant::query()->where('is_active', true);
        $lowCount = (clone $all)->whereColumn('stock', '<=', 'low_stock_threshold')->where('stock', '>', 0)->count();
        $outCount = (clone $all)->where('stock', '<=', 0)->count();
        $stockValue = (float) (clone $all)->selectRaw('coalesce(sum(stock * price), 0) as value')->value('value');

        $movements = StockMovement::query()
            ->with(['variant.product:id,name', 'user:id,name'])
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'sku' => $movement->variant?->sku,
                'product_name' => $movement->variant?->product?->name,
                'variant_name' => $movement->variant?->name,
                'delta' => (int) $movement->quantity,
                'reason' => $movement->reason,
                'reason_label' => ucfirst(str_replace('_', ' ', (string) $movement->reason)),
                'note' => $movement->note,
                'user_name' => $movement->user?->name,
                'created_at_label' => $movement->created_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            ])
            ->values()
            ->all();

        return Inertia::render('admin/stock/index', [
            'variants' => $variants,
            'filters' => $filters,
            'summary' => [
                'total' => (clone $all)->count(),
                'low' => $lowCount,
                'out' => $outCount,
                'value_label' => Kes::format($stockValue),
            ],
            'movements' => $movements,
        ]);
    }

    public function adjust(Request $request, ProductVariant $variant, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'delta' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'delta.required' => 'Enter how many units to add (e.g. 12) or remove (e.g. -2).',
            'delta.integer' => 'Enter a whole number of units.',
            'delta.not_in' => 'Enter a non-zero change, like 12 or -2.',
            'delta.min' => 'You can change stock by up to 1,000,000 units at a time.',
            'delta.max' => 'You can change stock by up to 1,000,000 units at a time.',
        ]);

        $newStock = DB::transaction(function () use ($variant, $validated, $request): int {
            $locked = ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
            $delta = (int) $validated['delta'];
            $newStock = $locked->stock + $delta;

            if ($newStock < 0) {
                throw ValidationException::withMessages([
                    'delta' => 'Stock cannot go below zero.',
                ]);
            }

            $locked->update(['stock' => $newStock]);
            StockMovement::record(
                $locked,
                $delta,
                'manual',
                $request->user()?->id,
                isset($validated['note']) && trim($validated['note']) !== '' ? trim($validated['note']) : null,
            );

            return $newStock;
        });

        $delta = (int) $validated['delta'];
        $audit->record(
            $request,
            'stock.adjusted',
            "Adjusted stock for {$variant->sku} by ".($delta > 0 ? '+' : '')."{$delta} (now {$newStock})",
            $variant,
            ['sku' => $variant->sku, 'delta' => $delta, 'stock_after' => $newStock, 'note' => $validated['note'] ?? null],
        );

        return back()->with('success', "Stock for {$variant->sku} adjusted to {$newStock}.");
    }
}
