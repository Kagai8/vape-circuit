import { ExportMenu } from '@/components/admin/export-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/admin-layout';
import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    BarChart3,
    Clock3,
    Package,
    ShoppingBag,
    TrendingUp,
    Users,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface ReportsProps {
    filters: { from: string; to: string };
    summary: {
        revenue: number;
        revenue_label: string;
        subtotal_label: string;
        delivery_fees_label: string;
        orders: number;
        paid_orders: number;
        average_order_value: number;
        average_order_value_label: string;
        pending: number;
        cancelled: number;
        new_customers: number;
    };
    daily: Array<{
        label: string;
        date: string;
        orders: number;
        paid: number;
        revenue: number;
        revenue_label: string;
        ratio: number;
    }>;
    topProducts: Array<{
        product_name: string;
        variant_name: string | null;
        units: number;
        revenue: number;
        revenue_label: string;
    }>;
    paymentBreakdown: Array<{
        method: string;
        label: string;
        orders: number;
        revenue_label: string;
    }>;
    statusBreakdown: Array<{
        status: string;
        label: string;
        count: number;
    }>;
    lowStock: Array<{
        product_name: string;
        variant_name: string;
        sku: string;
        stock: number;
        threshold: number;
    }>;
}

export default function ReportsIndex({
    filters,
    summary,
    daily,
    topProducts,
    paymentBreakdown,
    statusBreakdown,
    lowStock,
}: ReportsProps) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/admin/reports',
            { from, to },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const setPreset = (days: number) => {
        const end = new Date();
        const start = new Date();
        start.setDate(end.getDate() - (days - 1));
        const iso = (date: Date) => date.toISOString().slice(0, 10);
        setTo(iso(end));
        setFrom(iso(start));
        router.get(
            '/admin/reports',
            { from: iso(start), to: iso(end) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const cards = [
        {
            label: 'Revenue (paid orders)',
            value: summary.revenue_label,
            hint: `Subtotal ${summary.subtotal_label} · delivery ${summary.delivery_fees_label}`,
            icon: Banknote,
            tone: 'text-electric-600',
        },
        {
            label: 'Paid orders',
            value: String(summary.paid_orders),
            hint: `${summary.orders} orders placed in range`,
            icon: ShoppingBag,
            tone: 'text-electric-600',
        },
        {
            label: 'Average order value',
            value: summary.average_order_value_label,
            hint: 'Across paid orders',
            icon: TrendingUp,
            tone: 'text-success-600',
        },
        {
            label: 'New customers',
            value: String(summary.new_customers),
            hint: `${summary.pending} awaiting payment · ${summary.cancelled} cancelled/expired`,
            icon: Users,
            tone: 'text-electric-600',
        },
    ];

    return (
        <AdminLayout
            title="Reports"
            description="Sales, orders, customers and stock at a glance. Choose a date range and export the underlying orders."
            active="reports"
        >
            <div className="grid grid-cols-1 gap-5">
                <Card className="p-4 sm:p-5">
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                        <form
                            onSubmit={apply}
                            className="flex flex-wrap items-end gap-2"
                        >
                            <div>
                                <label
                                    htmlFor="report-from"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    From
                                </label>
                                <Input
                                    id="report-from"
                                    type="date"
                                    value={from}
                                    max={to}
                                    onChange={(event) =>
                                        setFrom(event.target.value)
                                    }
                                    className="h-10 w-40"
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor="report-to"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    To
                                </label>
                                <Input
                                    id="report-to"
                                    type="date"
                                    value={to}
                                    min={from}
                                    onChange={(event) =>
                                        setTo(event.target.value)
                                    }
                                    className="h-10 w-40"
                                />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">
                                Apply range
                            </Button>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {[
                                    { days: 7, label: '7 days' },
                                    { days: 30, label: '30 days' },
                                    { days: 90, label: '90 days' },
                                ].map((preset) => (
                                    <Button
                                        key={preset.days}
                                        type="button"
                                        size="xs"
                                        variant="ghost"
                                        onClick={() => setPreset(preset.days)}
                                    >
                                        {preset.label}
                                    </Button>
                                ))}
                            </div>
                        </form>
                        <ExportMenu table="reports" params={{ from, to }} />
                    </div>
                </Card>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => (
                        <Card key={card.label} className="p-4">
                            <p className="flex items-center gap-2 text-xs font-medium text-muted">
                                <card.icon
                                    aria-hidden="true"
                                    className={`size-4 ${card.tone}`}
                                />
                                {card.label}
                            </p>
                            <p className="mt-1 font-display text-2xl font-semibold text-ink">
                                {card.value}
                            </p>
                            <p className="mt-1 text-[11.5px] text-muted">
                                {card.hint}
                            </p>
                        </Card>
                    ))}
                </div>

                <Card className="p-4 sm:p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-ink">
                            <BarChart3
                                aria-hidden="true"
                                className="size-4 text-electric-600"
                            />
                            Revenue by day
                        </h2>
                        <span className="text-xs text-muted">
                            Paid orders only · {filters.from} to {filters.to}
                        </span>
                    </div>
                    {daily.length === 0 ? (
                        <p className="mt-3 text-sm text-muted">
                            No orders were placed in this range.
                        </p>
                    ) : (
                        <div className="mt-4 grid grid-cols-1 gap-2">
                            {daily.map((day) => (
                                <div
                                    key={day.date}
                                    className="grid grid-cols-[72px_minmax(0,1fr)_108px] items-center gap-3 text-xs"
                                >
                                    <span className="font-medium text-ink">
                                        {day.label}
                                    </span>
                                    <div className="h-5 overflow-hidden rounded-full bg-surface-muted">
                                        <div
                                            className="h-full rounded-full bg-electric-500"
                                            style={{
                                                width: `${Math.max(day.ratio, day.revenue > 0 ? 3 : 0)}%`,
                                            }}
                                            title={`${day.revenue_label} · ${day.paid} paid of ${day.orders} orders`}
                                        />
                                    </div>
                                    <span className="text-right text-muted">
                                        <strong className="text-ink">
                                            {day.revenue_label}
                                        </strong>
                                        <span className="block text-[10.5px]">
                                            {day.orders}{' '}
                                            {day.orders === 1
                                                ? 'order'
                                                : 'orders'}
                                        </span>
                                    </span>
                                </div>
                            ))}
                        </div>
                    )}
                </Card>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                    <Card className="p-4 sm:p-5">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-ink">
                            <Package
                                aria-hidden="true"
                                className="size-4 text-electric-600"
                            />
                            Top products by revenue
                        </h2>
                        {topProducts.length === 0 ? (
                            <p className="mt-3 text-sm text-muted">
                                No paid orders in this range yet.
                            </p>
                        ) : (
                            <Table className="mt-3">
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead className="pl-0">
                                            Product
                                        </TableHead>
                                        <TableHead className="px-2 text-right">
                                            Units
                                        </TableHead>
                                        <TableHead className="pr-0 pl-2 text-right">
                                            Revenue
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {topProducts.map((item, index) => (
                                        <TableRow
                                            key={`${item.product_name}-${index}`}
                                        >
                                            <TableCell className="pl-0">
                                                <p className="text-[13px] font-semibold text-ink">
                                                    {item.product_name}
                                                </p>
                                                {item.variant_name && (
                                                    <p className="text-[11.5px] text-muted">
                                                        {item.variant_name}
                                                    </p>
                                                )}
                                            </TableCell>
                                            <TableCell className="px-2 text-right text-[13px] text-ink">
                                                {item.units}
                                            </TableCell>
                                            <TableCell className="pr-0 pl-2 text-right text-[13px] font-semibold text-ink">
                                                {item.revenue_label}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </Card>

                    <div className="grid grid-cols-1 gap-5">
                        <Card className="p-4 sm:p-5">
                            <h2 className="text-base font-semibold text-ink">
                                Payment methods
                            </h2>
                            {paymentBreakdown.length === 0 ? (
                                <p className="mt-3 text-sm text-muted">
                                    No orders in this range.
                                </p>
                            ) : (
                                <ul className="mt-3 grid grid-cols-1 gap-2">
                                    {paymentBreakdown.map((item) => (
                                        <li
                                            key={item.method}
                                            className="flex items-center justify-between gap-3 border-b border-line pb-2 text-[13px] last:border-b-0 last:pb-0"
                                        >
                                            <span className="text-ink">
                                                {item.label}
                                            </span>
                                            <span className="text-right text-muted">
                                                <strong className="text-ink">
                                                    {item.revenue_label}
                                                </strong>{' '}
                                                · {item.orders}{' '}
                                                {item.orders === 1
                                                    ? 'order'
                                                    : 'orders'}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>

                        <Card className="p-4 sm:p-5">
                            <h2 className="flex items-center gap-2 text-base font-semibold text-ink">
                                <Clock3
                                    aria-hidden="true"
                                    className="size-4 text-electric-600"
                                />
                                Orders by status
                            </h2>
                            {statusBreakdown.length === 0 ? (
                                <p className="mt-3 text-sm text-muted">
                                    No orders in this range.
                                </p>
                            ) : (
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {statusBreakdown.map((item) => (
                                        <span
                                            key={item.status}
                                            className="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-1.5 text-xs text-ink"
                                        >
                                            {item.label}
                                            <strong>{item.count}</strong>
                                        </span>
                                    ))}
                                </div>
                            )}
                        </Card>
                    </div>
                </div>

                <Card className="p-4 sm:p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-ink">
                            <AlertTriangle
                                aria-hidden="true"
                                className="size-4 text-warning-600"
                            />
                            Low stock watchlist
                        </h2>
                        <Button asChild size="xs" variant="outline">
                            <a href="/admin/stock?state=low">Open stock</a>
                        </Button>
                    </div>
                    {lowStock.length === 0 ? (
                        <p className="mt-3 text-sm text-muted">
                            All active variants are above their low-stock threshold.
                        </p>
                    ) : (
                        <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            {lowStock.map((item) => (
                                <div
                                    key={item.sku}
                                    className="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface-subtle px-3 py-2.5 text-[13px]"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-semibold text-ink">
                                            {item.product_name}
                                        </p>
                                        <p className="truncate text-xs text-muted">
                                            {item.variant_name} · {item.sku}
                                        </p>
                                    </div>
                                    <Badge
                                        variant={
                                            item.stock <= 0 ? 'danger' : 'warning'
                                        }
                                    >
                                        {item.stock} left
                                    </Badge>
                                </div>
                            ))}
                        </div>
                    )}
                </Card>
            </div>
        </AdminLayout>
    );
}
