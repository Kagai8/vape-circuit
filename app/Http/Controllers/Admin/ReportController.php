<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Support\Kes;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $fromInput = $request->query('from');
        $toInput = $request->query('to');

        try {
            $to = is_string($toInput) && $toInput !== '' ? CarbonImmutable::parse($toInput) : CarbonImmutable::today();
        } catch (\Throwable) {
            $to = CarbonImmutable::today();
        }

        try {
            $from = is_string($fromInput) && $fromInput !== '' ? CarbonImmutable::parse($fromInput) : $to->subDays(29);
        } catch (\Throwable) {
            $from = $to->subDays(29);
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $start = $from->startOfDay();
        $end = $to->endOfDay();

        $base = Order::query()->whereBetween('placed_at', [$start, $end]);
        $paid = (clone $base)->whereNotNull('paid_at');

        $revenue = (float) (clone $paid)->sum('total');
        $subtotal = (float) (clone $paid)->sum('subtotal');
        $deliveryFees = (float) (clone $paid)->sum('delivery_fee');
        $paidCount = (clone $paid)->count();
        $totalOrders = (clone $base)->count();
        $pendingCount = (clone $base)->whereIn('status', [Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAYMENT_REVIEW])->count();
        $cancelledCount = (clone $base)->whereIn('status', [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED])->count();
        $newCustomers = Customer::query()->whereBetween('created_at', [$start, $end])->count();

        $daily = (clone $base)
            ->selectRaw('date(placed_at) as day, count(*) as orders_count, count(paid_at) as paid_count, coalesce(sum(case when paid_at is not null then total else 0 end), 0) as revenue')
            ->groupByRaw('date(placed_at)')
            ->orderBy('day')
            ->get()
            ->map(fn ($row): array => [
                'label' => CarbonImmutable::parse((string) $row->day)->format('j M'),
                'date' => (string) $row->day,
                'orders' => (int) $row->orders_count,
                'paid' => (int) $row->paid_count,
                'revenue' => (float) $row->revenue,
                'revenue_label' => Kes::format((float) $row->revenue),
            ])
            ->values()
            ->all();

        $maxDailyRevenue = collect($daily)->max('revenue') ?: 1;

        $topProducts = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.placed_at', [$start, $end])
            ->groupBy('order_items.product_name', 'order_items.variant_name')
            ->selectRaw('order_items.product_name, order_items.variant_name, sum(order_items.quantity) as units, sum(order_items.line_total) as revenue')
            ->orderByDesc('revenue')
            ->limit(8)
            ->get()
            ->map(fn ($row): array => [
                'product_name' => (string) $row->product_name,
                'variant_name' => $row->variant_name,
                'units' => (int) $row->units,
                'revenue' => (float) $row->revenue,
                'revenue_label' => Kes::format((float) $row->revenue),
            ])
            ->values()
            ->all();

        $paymentBreakdown = (clone $base)
            ->selectRaw("coalesce(payment_method, 'online') as method, count(*) as orders_count, coalesce(sum(case when paid_at is not null then total else 0 end), 0) as revenue")
            ->groupByRaw("coalesce(payment_method, 'online')")
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row): array => [
                'method' => (string) $row->method,
                'label' => match ((string) $row->method) {
                    Order::PAYMENT_MPESA => 'M-Pesa',
                    Order::PAYMENT_CARD => 'Card',
                    Order::PAYMENT_COD => 'Cash on delivery',
                    default => 'Online payment',
                },
                'orders' => (int) $row->orders_count,
                'revenue_label' => Kes::format((float) $row->revenue),
            ])
            ->values()
            ->all();

        $statusBreakdown = (clone $base)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->get()
            ->map(fn ($row): array => [
                'status' => (string) $row->status,
                'label' => Order::statusLabelFor((string) $row->status),
                'count' => (int) $row->aggregate,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();

        $lowStock = ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)
            ->whereColumn('stock', '<=', 'low_stock_threshold')
            ->orderBy('stock')
            ->limit(8)
            ->get()
            ->map(fn (ProductVariant $variant): array => [
                'product_name' => $variant->product?->name ?? 'Product',
                'variant_name' => $variant->name ?? 'Standard',
                'sku' => $variant->sku,
                'stock' => (int) $variant->stock,
                'threshold' => (int) $variant->low_stock_threshold,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/reports/index', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'summary' => [
                'revenue' => $revenue,
                'revenue_label' => Kes::format($revenue),
                'subtotal_label' => Kes::format($subtotal),
                'delivery_fees_label' => Kes::format($deliveryFees),
                'orders' => $totalOrders,
                'paid_orders' => $paidCount,
                'average_order_value' => $paidCount > 0 ? $revenue / $paidCount : 0,
                'average_order_value_label' => Kes::format($paidCount > 0 ? $revenue / $paidCount : 0),
                'pending' => $pendingCount,
                'cancelled' => $cancelledCount,
                'new_customers' => $newCustomers,
            ],
            'daily' => array_map(fn (array $day): array => [
                ...$day,
                'ratio' => $maxDailyRevenue > 0 ? round(($day['revenue'] / $maxDailyRevenue) * 100) : 0,
            ], $daily),
            'topProducts' => $topProducts,
            'paymentBreakdown' => $paymentBreakdown,
            'statusBreakdown' => $statusBreakdown,
            'lowStock' => $lowStock,
        ]);
    }
}
