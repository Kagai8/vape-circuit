import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import { ReceiptText, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface AdminOrderPaymentSummary {
    status: string;
    status_label: string;
    reference: string;
    method: string | null;
    provider_label: string;
}

interface AdminOrderRow {
    order_number: string;
    url: string;
    customer_name: string;
    customer_email: string;
    customer_phone: string;
    status: string;
    status_label: string;
    total: number;
    total_label: string;
    items_count: number;
    placed_at_label: string | null;
    payment: AdminOrderPaymentSummary | null;
}

interface OrdersIndexProps {
    orders: Paginated<AdminOrderRow>;
    filters: {
        q: string;
        status: string;
    };
    statuses: Array<{ value: string; label: string }>;
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

const orderBadge: Record<string, BadgeProps['variant']> = {
    pending_payment: 'brand',
    paid: 'success',
    payment_review: 'warning',
    expired: 'soft',
    cancelled: 'danger',
    refunded: 'navy',
};

const paymentBadge: Record<string, BadgeProps['variant']> = {
    pending: 'brand',
    successful: 'success',
    failed: 'danger',
    needs_review: 'warning',
    partially_refunded: 'warning',
    refunded: 'navy',
};

export default function OrdersIndex({
    orders,
    filters,
    statuses,
}: OrdersIndexProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const [status, setStatus] = useState(filters.status ?? '');

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = {};

        if (q.trim() !== '') {
            query.q = q.trim();
        }

        if (status !== '') {
            query.status = status;
        }

        router.get('/admin/orders', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const reset = () => {
        setQ('');
        setStatus('');
        router.get('/admin/orders', {}, { replace: true });
    };

    const hasFilters = filters.q !== '' || filters.status !== '';

    return (
        <AdminLayout
            title="Orders"
            description="Every order placed in the store, with its payment status, reservation and history."
            active="orders"
        >
            <div className="grid gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <form
                        onSubmit={apply}
                        className="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center"
                    >
                        <div className="relative min-w-0 flex-1 sm:max-w-sm">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                            />
                            <Input
                                value={q}
                                onChange={(event) => setQ(event.target.value)}
                                placeholder="Search order number, customer, email or phone"
                                aria-label="Search orders"
                                className="pl-10"
                            />
                        </div>
                        <label
                            className="sr-only"
                            htmlFor="filter-order-status"
                        >
                            Order status
                        </label>
                        <select
                            id="filter-order-status"
                            value={status}
                            onChange={(event) => setStatus(event.target.value)}
                            className={`${selectClass} sm:w-48`}
                        >
                            <option value="">All statuses</option>
                            {statuses.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </select>
                        <div className="flex items-center gap-2">
                            <Button type="submit" size="sm" variant="secondary">
                                Filter
                            </Button>
                            {hasFilters && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={reset}
                                >
                                    Clear
                                </Button>
                            )}
                        </div>
                    </form>
                </div>

                <p className="text-sm text-muted">
                    {orders.total === 0 ? (
                        'No orders found.'
                    ) : (
                        <>
                            Showing{' '}
                            <span className="font-semibold text-ink">
                                {orders.from}–{orders.to}
                            </span>{' '}
                            of{' '}
                            <span className="font-semibold text-ink">
                                {orders.total}
                            </span>{' '}
                            orders
                        </>
                    )}
                </p>

                {orders.data.length === 0 ? (
                    <EmptyState
                        icon={ReceiptText}
                        title={
                            hasFilters
                                ? 'No orders match these filters'
                                : 'No orders here yet'
                        }
                        description={
                            hasFilters
                                ? 'Try a different search term or status, or clear the filters to see every order.'
                                : 'Orders placed through checkout will appear here with their payment status and reservation.'
                        }
                        action={
                            hasFilters ? (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    onClick={reset}
                                >
                                    Clear filters
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="pl-5">
                                        Order
                                    </TableHead>
                                    <TableHead>Customer</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Items
                                    </TableHead>
                                    <TableHead>Total</TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Payment
                                    </TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="hidden xl:table-cell">
                                        Placed
                                    </TableHead>
                                    <TableHead className="pr-5 text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {orders.data.map((order) => (
                                    <TableRow key={order.order_number}>
                                        <TableCell className="pl-5">
                                            <Link
                                                href={order.url}
                                                className="font-mono text-[13px] font-semibold text-ink transition-colors hover:text-electric-600"
                                            >
                                                {order.order_number}
                                            </Link>
                                            <p className="mt-0.5 font-mono text-[11px] text-muted lg:hidden">
                                                {order.payment?.reference ??
                                                    'No payment yet'}
                                            </p>
                                        </TableCell>
                                        <TableCell>
                                            <p className="text-sm font-semibold text-ink">
                                                {order.customer_name}
                                            </p>
                                            <p className="hidden truncate text-[12px] text-muted sm:block">
                                                {order.customer_email}
                                            </p>
                                        </TableCell>
                                        <TableCell className="hidden text-[13px] md:table-cell">
                                            {order.items_count}{' '}
                                            {order.items_count === 1
                                                ? 'item'
                                                : 'items'}
                                        </TableCell>
                                        <TableCell className="text-[13px] font-semibold whitespace-nowrap text-ink">
                                            {order.total_label}
                                        </TableCell>
                                        <TableCell className="hidden lg:table-cell">
                                            {order.payment ? (
                                                <div className="grid gap-1">
                                                    <Badge
                                                        variant={
                                                            paymentBadge[
                                                                order.payment
                                                                    .status
                                                            ] ?? 'soft'
                                                        }
                                                    >
                                                        {
                                                            order.payment
                                                                .status_label
                                                        }
                                                    </Badge>
                                                    <span className="font-mono text-[11px] text-muted">
                                                        {
                                                            order.payment
                                                                .reference
                                                        }
                                                    </span>
                                                </div>
                                            ) : (
                                                <span className="text-[12.5px] text-muted">
                                                    No payment yet
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    orderBadge[order.status] ??
                                                    'soft'
                                                }
                                            >
                                                {order.status_label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="hidden text-[12.5px] whitespace-nowrap text-muted xl:table-cell">
                                            {order.placed_at_label ?? '—'}
                                        </TableCell>
                                        <TableCell className="pr-5 text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="secondary"
                                            >
                                                <Link href={order.url}>
                                                    View
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                )}

                <Pagination
                    currentPage={orders.current_page}
                    lastPage={orders.last_page}
                    hrefForPage={(page) =>
                        orders.links[page]?.url ?? `/admin/orders?page=${page}`
                    }
                />
            </div>
        </AdminLayout>
    );
}
