import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Pagination } from '@/components/ui/pagination';
import AccountLayout from '@/layouts/account-layout';
import type { Paginated } from '@/types/catalogue';
import { Link } from '@inertiajs/react';
import { ArrowRight, FileText, PackageSearch } from 'lucide-react';

interface AccountOrderRow {
    order_number: string;
    url: string;
    invoice_url: string;
    status: string;
    status_label: string;
    items_count: number;
    total_label: string;
    placed_at_label: string | null;
    payment: {
        status: string;
        status_label: string;
        reference: string;
    } | null;
}

interface OrdersIndexProps {
    orders: Paginated<AccountOrderRow>;
}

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

export default function OrdersIndex({ orders }: OrdersIndexProps) {
    return (
        <AccountLayout
            title="Order history"
            description="Every order on your account, with its live status and printable invoice."
            active="orders"
        >
            <div className="grid gap-5">
                {orders.data.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={PackageSearch}
                            title="No orders yet"
                            description="When you place an order while signed in, it will appear here with its status timeline."
                            action={
                                <Button asChild size="sm">
                                    <Link href="/shop">
                                        Browse the shop
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            }
                        />
                    </Card>
                ) : (
                    <>
                        <p className="text-sm text-muted">
                            Showing{' '}
                            <span className="font-semibold text-ink">
                                {orders.from}–{orders.to}
                            </span>{' '}
                            of{' '}
                            <span className="font-semibold text-ink">
                                {orders.total}
                            </span>{' '}
                            {orders.total === 1 ? 'order' : 'orders'}
                        </p>

                        <ul className="grid gap-3">
                            {orders.data.map((order) => (
                                <li key={order.order_number}>
                                    <Card className="p-4 sm:p-5">
                                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Link
                                                        href={order.url}
                                                        className="font-mono text-sm font-semibold text-ink transition-colors hover:text-electric-600"
                                                    >
                                                        {order.order_number}
                                                    </Link>
                                                    <Badge
                                                        variant={
                                                            orderBadge[
                                                                order.status
                                                            ] ?? 'soft'
                                                        }
                                                    >
                                                        {order.status_label}
                                                    </Badge>
                                                </div>
                                                <p className="mt-1.5 text-[13px] text-muted">
                                                    {order.placed_at_label ??
                                                        '—'}
                                                    <span className="mx-1.5 text-line-strong">
                                                        ·
                                                    </span>
                                                    {order.items_count}{' '}
                                                    {order.items_count === 1
                                                        ? 'item'
                                                        : 'items'}
                                                    <span className="mx-1.5 text-line-strong">
                                                        ·
                                                    </span>
                                                    {order.total_label}
                                                </p>
                                                {order.payment && (
                                                    <p className="mt-1 font-mono text-[11px] text-muted">
                                                        {order.payment
                                                            .status_label ??
                                                            order.payment
                                                                .status}{' '}
                                                        ·{' '}
                                                        {
                                                            order.payment
                                                                .reference
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="secondary"
                                                >
                                                    <Link href={order.url}>
                                                        View order
                                                        <ArrowRight
                                                            aria-hidden="true"
                                                        />
                                                    </Link>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <a
                                                        href={
                                                            order.invoice_url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        <FileText
                                                            aria-hidden="true"
                                                        />
                                                        Invoice
                                                    </a>
                                                </Button>
                                            </div>
                                        </div>
                                    </Card>
                                </li>
                            ))}
                        </ul>

                        <Pagination
                            currentPage={orders.current_page}
                            lastPage={orders.last_page}
                            hrefForPage={(page) =>
                                orders.links[page]?.url ??
                                `/account/orders?page=${page}`
                            }
                        />
                    </>
                )}
            </div>
        </AccountLayout>
    );
}
