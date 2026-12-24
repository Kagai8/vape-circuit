import { ExportMenu } from '@/components/admin/export-menu';
import {
    OrderActionDialog,
    type AdminOrderActionRow,
    type OrderActionType,
} from '@/components/admin/order-action-dialog';
import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Pagination, perPageParam } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/admin-layout';
import type { SharedPageProps } from '@/types';
import type { Paginated } from '@/types/catalogue';
import { Link, router, usePage } from '@inertiajs/react';
import { Plus, ReceiptText, Search, Truck } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

type AdminOrderRow = AdminOrderActionRow;

interface OrdersIndexProps {
    orders: Paginated<AdminOrderRow>;
    filters: {
        q: string;
        status: string;
        payment_status: string;
        queue: string;
    };
    queues: Array<{ value: string; label: string; count: number }>;
    statuses: Array<{ value: string; label: string }>;
    paymentStatuses: Array<{ value: string; label: string }>;
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

const orderBadge: Record<string, BadgeProps['variant']> = {
    pending_payment: 'brand',
    paid: 'success',
    processing: 'brand',
    dispatched: 'warning',
    delivered: 'success',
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

const bulkActions = [
    { value: 'processing', label: 'Mark preparing (packing)' },
    { value: 'dispatched', label: 'Mark dispatched' },
    { value: 'delivered', label: 'Mark delivered' },
    { value: 'cancelled', label: 'Cancel orders (restock)' },
];

export default function OrdersIndex({
    orders,
    filters,
    queues,
    statuses,
    paymentStatuses,
}: OrdersIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const canManage =
        auth?.user?.permissions.includes('orders.manage') ?? false;

    const [q, setQ] = useState(filters.q ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [paymentStatus, setPaymentStatus] = useState(
        filters.payment_status ?? '',
    );
    const [queue, setQueue] = useState(filters.queue ?? '');
    const perPage = perPageParam(orders.per_page);
    const [selected, setSelected] = useState<string[]>([]);
    const [bulkAction, setBulkAction] = useState('processing');
    const [bulkNote, setBulkNote] = useState('');
    const [courierName, setCourierName] = useState('');
    const [courierType, setCourierType] = useState('');
    const [courierCost, setCourierCost] = useState('');
    const [trackingReference, setTrackingReference] = useState('');
    const [deliveredTo, setDeliveredTo] = useState('');
    const [bulkProcessing, setBulkProcessing] = useState(false);
    const [modal, setModal] = useState<{
        order: AdminOrderRow;
        action: OrderActionType;
        target?: string;
    } | null>(null);

    const openStatus = (order: AdminOrderRow, target: string) =>
        setModal({ order, action: 'status', target });
    const openCancel = (order: AdminOrderRow) =>
        setModal({ order, action: 'cancel' });
    const openRefund = (order: AdminOrderRow) =>
        setModal({ order, action: 'refund' });

    const statusSelect = (order: AdminOrderRow, compact = false) => (
        <select
            aria-label={`Change status for order ${order.order_number}`}
            value=""
            disabled={!canManage || order.actions.targets.length === 0}
            onChange={(event) => {
                const value = event.target.value;
                event.target.value = '';
                if (value) {
                    openStatus(order, value);
                }
            }}
            className={[
                'rounded-full border border-line bg-surface font-semibold text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none disabled:opacity-50',
                compact ? 'h-9 w-full px-3 text-[13px]' : 'h-8 px-2.5 text-xs',
            ].join(' ')}
        >
            <option value="">
                {order.actions.targets.length === 0
                    ? 'No status actions'
                    : 'Change status…'}
            </option>
            {order.actions.targets.map((item) => (
                <option key={item.value} value={item.value}>
                    {item.value === 'processing'
                        ? 'Mark preparing'
                        : item.value === 'dispatched'
                          ? 'Dispatch…'
                          : item.value === 'delivered'
                            ? 'Mark delivered…'
                            : item.label}
                </option>
            ))}
        </select>
    );

    const allOnPageSelected = useMemo(
        () =>
            orders.data.length > 0 &&
            orders.data.every((order) => selected.includes(order.order_number)),
        [orders.data, selected],
    );

    const buildQuery = (overrides: Record<string, string> = {}) => {
        const values = {
            q: q.trim(),
            status,
            payment_status: paymentStatus,
            queue,
            per_page: perPage ?? '',
            ...overrides,
        };
        const query: Record<string, string> = {};

        Object.entries(values).forEach(([key, value]) => {
            if (value !== '') {
                query[key] = value;
            }
        });

        return query;
    };

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        setSelected([]);
        router.get('/admin/orders', buildQuery(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const switchQueue = (value: string) => {
        setQueue(value);
        setSelected([]);
        router.get('/admin/orders', buildQuery({ queue: value, status: '' }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const reset = () => {
        setQ('');
        setStatus('');
        setPaymentStatus('');
        setQueue('');
        setSelected([]);
        router.get(
            '/admin/orders',
            perPage !== null ? { per_page: perPage } : {},
            { replace: true },
        );
    };

    const toggleOrder = (orderNumber: string) => {
        setSelected((current) =>
            current.includes(orderNumber)
                ? current.filter((item) => item !== orderNumber)
                : [...current, orderNumber],
        );
    };

    const toggleAll = () => {
        if (allOnPageSelected) {
            setSelected((current) =>
                current.filter(
                    (item) =>
                        !orders.data.some(
                            (order) => order.order_number === item,
                        ),
                ),
            );

            return;
        }

        setSelected((current) => [
            ...new Set([
                ...current,
                ...orders.data.map((order) => order.order_number),
            ]),
        ]);
    };

    const submitBulk = () => {
        if (selected.length === 0) {
            return;
        }

        router.post(
            '/admin/orders/bulk',
            {
                order_numbers: selected,
                action: bulkAction,
                note: bulkNote.trim() || null,
                courier_name: courierName.trim() || null,
                courier_type: courierType || null,
                courier_cost:
                    courierCost.trim() !== '' ? Number(courierCost) : null,
                tracking_reference: trackingReference.trim() || null,
                delivered_to: deliveredTo.trim() || null,
            },
            {
                preserveScroll: true,
                onStart: () => setBulkProcessing(true),
                onFinish: () => setBulkProcessing(false),
                onSuccess: () => {
                    setSelected([]);
                    setBulkNote('');
                    setCourierName('');
                    setCourierType('');
                    setCourierCost('');
                    setTrackingReference('');
                    setDeliveredTo('');
                },
            },
        );
    };

    const hasFilters =
        filters.q !== '' ||
        filters.status !== '' ||
        filters.payment_status !== '' ||
        filters.queue !== '';

    return (
        <AdminLayout
            title="Orders"
            description="Work the fulfilment queue, update orders in bulk, print packing slips and keep every payment on track."
            active="orders"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <ExportMenu table="orders" />
                    {canManage && (
                        <Button asChild size="sm">
                            <Link href="/admin/orders/create">
                                <Plus aria-hidden="true" />
                                New manual order
                            </Link>
                        </Button>
                    )}
                </div>

                <div
                    className="flex flex-wrap gap-2"
                    role="tablist"
                    aria-label="Fulfilment queues"
                >
                    {queues.map((item) => {
                        const isActive = queue === item.value;

                        return (
                            <button
                                key={item.value || 'all'}
                                type="button"
                                role="tab"
                                aria-selected={isActive}
                                onClick={() => switchQueue(item.value)}
                                className={[
                                    'inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-[13px] font-semibold transition-colors',
                                    isActive
                                        ? 'border-electric-500 bg-electric-50 text-electric-700'
                                        : 'border-line bg-surface text-ink-soft hover:border-electric-200 hover:text-ink',
                                ].join(' ')}
                            >
                                {item.label}
                                <span
                                    className={[
                                        'rounded-full px-2 py-0.5 font-mono text-[11px]',
                                        isActive
                                            ? 'bg-electric-500 text-white'
                                            : 'bg-surface-muted text-muted',
                                    ].join(' ')}
                                >
                                    {item.count}
                                </span>
                            </button>
                        );
                    })}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <form
                        onSubmit={apply}
                        className="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center"
                    >
                        <div className="relative min-w-0 flex-1 sm:max-w-xs">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                            />
                            <Input
                                value={q}
                                onChange={(event) => setQ(event.target.value)}
                                placeholder="Search order, customer, phone or payment ref"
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
                            className={`${selectClass} sm:w-44`}
                        >
                            <option value="">All statuses</option>
                            {statuses.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </select>
                        <label
                            className="sr-only"
                            htmlFor="filter-payment-status"
                        >
                            Payment status
                        </label>
                        <select
                            id="filter-payment-status"
                            value={paymentStatus}
                            onChange={(event) =>
                                setPaymentStatus(event.target.value)
                            }
                            className={`${selectClass} sm:w-44`}
                        >
                            <option value="">All payments</option>
                            {paymentStatuses.map((item) => (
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

                {canManage && selected.length > 0 && (
                    <Card className="border-electric-200 bg-electric-50/40 p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p className="flex items-center gap-2 text-sm font-semibold text-ink">
                                    <Truck
                                        aria-hidden="true"
                                        className="size-4 text-electric-600"
                                    />
                                    {selected.length} order
                                    {selected.length === 1 ? '' : 's'} selected
                                </p>
                                <p className="mt-0.5 text-xs text-muted">
                                    Only valid transitions apply; any failed
                                    orders are reported back clearly.
                                </p>
                            </div>
                            <Button
                                type="button"
                                size="xs"
                                variant="ghost"
                                onClick={() => setSelected([])}
                            >
                                Clear selection
                            </Button>
                        </div>
                        <div className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                            <div>
                                <label
                                    htmlFor="bulk-action"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    Action
                                </label>
                                <select
                                    id="bulk-action"
                                    value={bulkAction}
                                    onChange={(event) =>
                                        setBulkAction(event.target.value)
                                    }
                                    className={`${selectClass} h-10`}
                                >
                                    {bulkActions.map((action) => (
                                        <option
                                            key={action.value}
                                            value={action.value}
                                        >
                                            {action.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label
                                    htmlFor="bulk-note"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    Note (optional)
                                </label>
                                <Input
                                    id="bulk-note"
                                    value={bulkNote}
                                    onChange={(event) =>
                                        setBulkNote(event.target.value)
                                    }
                                    placeholder="Packed by..."
                                    className="h-10"
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor="bulk-courier-type"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    Courier type
                                </label>
                                <select
                                    id="bulk-courier-type"
                                    value={courierType}
                                    onChange={(event) =>
                                        setCourierType(event.target.value)
                                    }
                                    className={`${selectClass} h-10`}
                                >
                                    <option value="">
                                        Select courier type…
                                    </option>
                                    <option value="own_driver">
                                        Own driver
                                    </option>
                                    <option value="external">
                                        External courier
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label
                                    htmlFor="bulk-courier-cost"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    Courier cost (KSh)
                                </label>
                                <Input
                                    id="bulk-courier-cost"
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    inputMode="decimal"
                                    value={courierCost}
                                    onChange={(event) =>
                                        setCourierCost(event.target.value)
                                    }
                                    placeholder="e.g. 250"
                                    className="h-10"
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor="bulk-courier"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    Courier name (optional)
                                </label>
                                <Input
                                    id="bulk-courier"
                                    value={courierName}
                                    onChange={(event) =>
                                        setCourierName(event.target.value)
                                    }
                                    placeholder="e.g. Bolt, Uber, rider name"
                                    className="h-10"
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor="bulk-tracking"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    Tracking (optional)
                                </label>
                                <Input
                                    id="bulk-tracking"
                                    value={trackingReference}
                                    onChange={(event) =>
                                        setTrackingReference(event.target.value)
                                    }
                                    placeholder="Rider or parcel ref"
                                    className="h-10"
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor="bulk-delivered-to"
                                    className="mb-1 block text-xs font-semibold text-ink-soft"
                                >
                                    Received by (optional)
                                </label>
                                <Input
                                    id="bulk-delivered-to"
                                    value={deliveredTo}
                                    onChange={(event) =>
                                        setDeliveredTo(event.target.value)
                                    }
                                    placeholder="Name"
                                    className="h-10"
                                />
                            </div>
                        </div>
                        <div className="mt-3 flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                disabled={bulkProcessing}
                                onClick={submitBulk}
                            >
                                {bulkProcessing
                                    ? 'Updating…'
                                    : `Apply to ${selected.length} order${selected.length === 1 ? '' : 's'}`}
                            </Button>
                            <span className="text-xs text-muted">
                                Courier type, name, tracking and internal cost
                                are saved when marking dispatched; received-by
                                when marking delivered.
                            </span>
                        </div>
                    </Card>
                )}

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
                                ? 'Try a different search term, queue or filter — or clear filters to see every order.'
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
                    <>
                        <div className="grid grid-cols-1 gap-3 md:hidden">
                            {orders.data.map((order) => (
                                <Card key={order.order_number} className="p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="flex min-w-0 items-start gap-2.5">
                                            {canManage && (
                                                <input
                                                    type="checkbox"
                                                    checked={selected.includes(
                                                        order.order_number,
                                                    )}
                                                    onChange={() =>
                                                        toggleOrder(
                                                            order.order_number,
                                                        )
                                                    }
                                                    aria-label={`Select order ${order.order_number}`}
                                                    className="mt-0.5 size-4 rounded border-line"
                                                />
                                            )}
                                            <div className="min-w-0">
                                                <Link
                                                    href={order.url}
                                                    className="font-mono text-[13px] font-semibold text-ink transition-colors hover:text-electric-600"
                                                >
                                                    {order.order_number}
                                                </Link>
                                                <p className="mt-1 text-[12px] text-muted">
                                                    Placed{' '}
                                                    {order.placed_at_label ??
                                                        '—'}
                                                </p>
                                            </div>
                                        </div>
                                        <Badge
                                            variant={
                                                orderBadge[order.status] ??
                                                'soft'
                                            }
                                        >
                                            {order.status_label}
                                        </Badge>
                                    </div>
                                    <div className="mt-3 grid grid-cols-1 gap-2 border-t border-line pt-3 text-[13px]">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <span className="font-semibold text-ink">
                                                {order.customer_name}
                                            </span>
                                            {order.is_guest && (
                                                <Badge variant="soft">
                                                    Guest
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="truncate text-[12px] text-muted">
                                            {order.customer_email}
                                        </p>
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-semibold text-ink">
                                                {order.total_label}
                                            </span>
                                            <span className="text-[12px] text-muted">
                                                {order.items_count}{' '}
                                                {order.items_count === 1
                                                    ? 'item'
                                                    : 'items'}
                                            </span>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {order.payment ? (
                                                <>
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
                                                </>
                                            ) : (
                                                <span className="text-[12px] text-muted">
                                                    No payment yet
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    {canManage &&
                                        (order.actions.targets.length > 0 ||
                                            order.actions.can_cancel ||
                                            order.actions.can_refund) && (
                                            <div className="mt-3 grid grid-cols-1 gap-2 border-t border-line pt-3">
                                                {order.actions.targets.length >
                                                    0 &&
                                                    statusSelect(order, true)}
                                                <div className="flex flex-wrap gap-2">
                                                    {order.actions
                                                        .can_cancel && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openCancel(
                                                                    order,
                                                                )
                                                            }
                                                        >
                                                            Cancel order
                                                        </Button>
                                                    )}
                                                    {order.actions
                                                        .can_refund && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openRefund(
                                                                    order,
                                                                )
                                                            }
                                                        >
                                                            Refund{' '}
                                                            {
                                                                order.actions
                                                                    .refundable_amount_label
                                                            }
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="secondary"
                                        className="mt-3 w-full"
                                    >
                                        <Link href={order.url}>View order</Link>
                                    </Button>
                                </Card>
                            ))}
                        </div>

                        <div className="hidden md:block">
                            <Card className="overflow-hidden">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="hover:bg-transparent">
                                            {canManage && (
                                                <TableHead className="w-10 pr-1 pl-5">
                                                    <input
                                                        type="checkbox"
                                                        checked={
                                                            allOnPageSelected
                                                        }
                                                        onChange={toggleAll}
                                                        aria-label="Select all orders on this page"
                                                        className="size-4 rounded border-line"
                                                    />
                                                </TableHead>
                                            )}
                                            <TableHead
                                                className={
                                                    canManage
                                                        ? 'pr-3'
                                                        : 'pr-3 pl-5'
                                                }
                                            >
                                                Order
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Customer
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Total
                                            </TableHead>
                                            <TableHead className="hidden px-3 xl:table-cell">
                                                Payment
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Status
                                            </TableHead>
                                            <TableHead className="pr-5 pl-3 text-right">
                                                Actions
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {orders.data.map((order) => (
                                            <TableRow
                                                key={order.order_number}
                                                className={
                                                    selected.includes(
                                                        order.order_number,
                                                    )
                                                        ? 'bg-electric-50/50'
                                                        : undefined
                                                }
                                            >
                                                {canManage && (
                                                    <TableCell className="w-10 pr-1 pl-5">
                                                        <input
                                                            type="checkbox"
                                                            checked={selected.includes(
                                                                order.order_number,
                                                            )}
                                                            onChange={() =>
                                                                toggleOrder(
                                                                    order.order_number,
                                                                )
                                                            }
                                                            aria-label={`Select order ${order.order_number}`}
                                                            className="size-4 rounded border-line"
                                                        />
                                                    </TableCell>
                                                )}
                                                <TableCell
                                                    className={
                                                        canManage
                                                            ? 'pr-3'
                                                            : 'pr-3 pl-5'
                                                    }
                                                >
                                                    <Link
                                                        href={order.url}
                                                        className="font-mono text-[13px] font-semibold whitespace-nowrap text-ink transition-colors hover:text-electric-600"
                                                    >
                                                        {order.order_number}
                                                    </Link>
                                                    <p className="mt-0.5 text-[12px] whitespace-nowrap text-muted">
                                                        {order.placed_at_label ??
                                                            '—'}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="px-3">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <p className="text-sm font-semibold text-ink">
                                                            {
                                                                order.customer_name
                                                            }
                                                        </p>
                                                        {order.is_guest && (
                                                            <Badge variant="soft">
                                                                Guest
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="hidden max-w-[150px] truncate text-[12px] text-muted sm:block xl:max-w-[200px]">
                                                        {order.customer_email}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="px-3">
                                                    <p className="text-[13px] font-semibold whitespace-nowrap text-ink">
                                                        {order.total_label}
                                                    </p>
                                                    <p className="mt-0.5 text-[12px] whitespace-nowrap text-muted">
                                                        {order.items_count}{' '}
                                                        {order.items_count === 1
                                                            ? 'item'
                                                            : 'items'}
                                                        {' · '}
                                                        {order.is_pickup
                                                            ? 'Pickup'
                                                            : `+ ${order.delivery_fee_label} delivery`}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="hidden px-3 xl:table-cell">
                                                    {order.payment ? (
                                                        <div className="grid grid-cols-1 gap-1">
                                                            <Badge
                                                                variant={
                                                                    paymentBadge[
                                                                        order
                                                                            .payment
                                                                            .status
                                                                    ] ?? 'soft'
                                                                }
                                                            >
                                                                {
                                                                    order
                                                                        .payment
                                                                        .status_label
                                                                }
                                                            </Badge>
                                                            <span className="font-mono text-[11px] text-muted">
                                                                {
                                                                    order
                                                                        .payment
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
                                                <TableCell className="px-3">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <Badge
                                                            variant={
                                                                orderBadge[
                                                                    order.status
                                                                ] ?? 'soft'
                                                            }
                                                        >
                                                            {order.status_label}
                                                        </Badge>
                                                        {order.delivery_method ===
                                                            'pickup' && (
                                                            <Badge variant="outline">
                                                                Pickup
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <div className="mt-1 grid grid-cols-1 gap-1 xl:hidden">
                                                        {order.payment ? (
                                                            <>
                                                                <Badge
                                                                    variant={
                                                                        paymentBadge[
                                                                            order
                                                                                .payment
                                                                                .status
                                                                        ] ??
                                                                        'soft'
                                                                    }
                                                                    className="w-fit"
                                                                >
                                                                    {
                                                                        order
                                                                            .payment
                                                                            .status_label
                                                                    }
                                                                </Badge>
                                                                <span className="max-w-[130px] font-mono text-[11px] break-all text-muted">
                                                                    {
                                                                        order
                                                                            .payment
                                                                            .reference
                                                                    }
                                                                </span>
                                                            </>
                                                        ) : (
                                                            <span className="text-[12px] text-muted">
                                                                No payment yet
                                                            </span>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="pr-5 pl-3 text-right">
                                                    <div className="flex flex-wrap items-center justify-end gap-1.5">
                                                        {canManage &&
                                                            order.actions
                                                                .targets
                                                                .length > 0 && (
                                                                <div className="w-[132px]">
                                                                    {statusSelect(
                                                                        order,
                                                                    )}
                                                                </div>
                                                            )}
                                                        {canManage &&
                                                            order.actions
                                                                .can_cancel && (
                                                                <Button
                                                                    type="button"
                                                                    size="xs"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        openCancel(
                                                                            order,
                                                                        )
                                                                    }
                                                                >
                                                                    Cancel
                                                                </Button>
                                                            )}
                                                        {canManage &&
                                                            order.actions
                                                                .can_refund && (
                                                                <Button
                                                                    type="button"
                                                                    size="xs"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        openRefund(
                                                                            order,
                                                                        )
                                                                    }
                                                                >
                                                                    Refund
                                                                </Button>
                                                            )}
                                                        <Button
                                                            asChild
                                                            size="xs"
                                                            variant="secondary"
                                                        >
                                                            <Link
                                                                href={order.url}
                                                            >
                                                                View
                                                            </Link>
                                                        </Button>
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </Card>
                        </div>
                    </>
                )}

                <Pagination
                    currentPage={orders.current_page}
                    lastPage={orders.last_page}
                    perPage={orders.per_page}
                    total={orders.total}
                    hrefForPage={(page) =>
                        orders.links[page]?.url ?? `/admin/orders?page=${page}`
                    }
                />

                <OrderActionDialog
                    open={modal !== null}
                    order={modal?.order ?? null}
                    action={modal?.action ?? 'status'}
                    target={modal?.target}
                    onOpenChange={(open) => {
                        if (!open) {
                            setModal(null);
                        }
                    }}
                />
            </div>
        </AdminLayout>
    );
}
