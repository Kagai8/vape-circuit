import { ExportMenu } from '@/components/admin/export-menu';
import { Badge } from '@/components/ui/badge';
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
import type { Paginated } from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import { Search, Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface CustomerRow {
    customer_key: string;
    name: string;
    email: string;
    phone: string;
    orders_count: number;
    lifetime_value: number;
    lifetime_value_label: string;
    last_order_at_label: string | null;
    has_account: boolean;
    url: string;
}

interface CustomersIndexProps {
    customers: Paginated<CustomerRow>;
    filters: { q: string };
}

export default function CustomersIndex({
    customers,
    filters,
}: CustomersIndexProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const perPage = perPageParam(customers.per_page);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = {};
        if (q.trim() !== '') query.q = q.trim();
        if (perPage !== null) query.per_page = perPage;
        router.get('/admin/customers', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const hasFilters = filters.q !== '';

    return (
        <AdminLayout
            title="Customers"
            description="Everyone who has ordered — contact details, lifetime value, order history and notes."
            active="customers"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="customers" />
                </div>
                <form
                    onSubmit={apply}
                    className="flex flex-wrap items-center gap-2"
                >
                    <div className="relative min-w-0 flex-1 sm:max-w-xs">
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                        />
                        <Input
                            value={q}
                            onChange={(event) => setQ(event.target.value)}
                            placeholder="Search name, email, phone or order number"
                            aria-label="Search customers"
                            className="pl-10"
                        />
                    </div>
                    <Button type="submit" size="sm" variant="secondary">
                        Search
                    </Button>
                    {hasFilters && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                setQ('');
                                router.get(
                                    '/admin/customers',
                                    perPage !== null
                                        ? { per_page: perPage }
                                        : {},
                                    {
                                        replace: true,
                                    },
                                );
                            }}
                        >
                            Clear
                        </Button>
                    )}
                </form>

                <p className="text-sm text-muted">
                    {customers.total === 0 ? (
                        'No customers found.'
                    ) : (
                        <>
                            Showing{' '}
                            <span className="font-semibold text-ink">
                                {customers.from}–{customers.to}
                            </span>{' '}
                            of{' '}
                            <span className="font-semibold text-ink">
                                {customers.total}
                            </span>{' '}
                            customers
                        </>
                    )}
                </p>

                {customers.data.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title={
                            hasFilters
                                ? 'No customers match that search'
                                : 'No customers yet'
                        }
                        description={
                            hasFilters
                                ? 'Try a different name, email, phone number or order number.'
                                : 'Customers appear here as soon as an order is placed.'
                        }
                    />
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-3 md:hidden">
                            {customers.data.map((customer) => (
                                <Card key={customer.email} className="p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <Link
                                                href={customer.url}
                                                className="text-sm font-semibold text-ink hover:text-electric-600"
                                            >
                                                {customer.name}
                                            </Link>
                                            <p className="mt-0.5 truncate text-xs text-muted">
                                                {customer.email}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted">
                                                {customer.phone}
                                            </p>
                                        </div>
                                        {customer.has_account ? (
                                            <Badge variant="success">
                                                Account
                                            </Badge>
                                        ) : (
                                            <Badge variant="soft">Guest</Badge>
                                        )}
                                    </div>
                                    <div className="mt-3 grid grid-cols-2 gap-2 border-t border-line pt-3 text-sm">
                                        <div>
                                            <p className="text-[11px] text-muted">
                                                Orders
                                            </p>
                                            <p className="font-semibold text-ink">
                                                {customer.orders_count}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-[11px] text-muted">
                                                Lifetime value
                                            </p>
                                            <p className="font-semibold text-ink">
                                                {customer.lifetime_value_label}
                                            </p>
                                        </div>
                                    </div>
                                    <p className="mt-2 text-xs text-muted">
                                        Last order{' '}
                                        {customer.last_order_at_label ?? '—'}
                                    </p>
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="secondary"
                                        className="mt-3 w-full"
                                    >
                                        <Link href={customer.url}>
                                            View customer
                                        </Link>
                                    </Button>
                                </Card>
                            ))}
                        </div>

                        <div className="hidden md:block">
                            <Card className="overflow-hidden">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="hover:bg-transparent">
                                            <TableHead className="pr-3 pl-5">
                                                Customer
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Phone
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Orders
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Lifetime value
                                            </TableHead>
                                            <TableHead className="hidden px-3 lg:table-cell">
                                                Last order
                                            </TableHead>
                                            <TableHead className="pr-5 pl-3 text-right">
                                                Actions
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {customers.data.map((customer) => (
                                            <TableRow key={customer.email}>
                                                <TableCell className="pr-3 pl-5">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <Link
                                                            href={customer.url}
                                                            className="text-sm font-semibold text-ink hover:text-electric-600"
                                                        >
                                                            {customer.name}
                                                        </Link>
                                                        {customer.has_account ? (
                                                            <Badge variant="success">
                                                                Account
                                                            </Badge>
                                                        ) : (
                                                            <Badge variant="soft">
                                                                Guest
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="max-w-[220px] truncate text-xs text-muted">
                                                        {customer.email}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="px-3 text-[13px] text-ink-soft">
                                                    {customer.phone}
                                                </TableCell>
                                                <TableCell className="px-3 text-[13px] font-semibold text-ink">
                                                    {customer.orders_count}
                                                </TableCell>
                                                <TableCell className="px-3 text-[13px] font-semibold text-ink">
                                                    {
                                                        customer.lifetime_value_label
                                                    }
                                                </TableCell>
                                                <TableCell className="hidden px-3 text-[12px] text-muted lg:table-cell">
                                                    {customer.last_order_at_label ??
                                                        '—'}
                                                </TableCell>
                                                <TableCell className="pr-5 pl-3 text-right">
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="secondary"
                                                    >
                                                        <Link
                                                            href={customer.url}
                                                        >
                                                            View
                                                        </Link>
                                                    </Button>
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
                    currentPage={customers.current_page}
                    lastPage={customers.last_page}
                    perPage={customers.per_page}
                    total={customers.total}
                    hrefForPage={(page) => {
                        const params = new URLSearchParams();
                        if (filters.q) {
                            params.set('q', filters.q);
                        }
                        if (page > 1) {
                            params.set('page', String(page));
                        }
                        const query = params.toString();
                        return `/admin/customers${query ? `?${query}` : ''}`;
                    }}
                />
            </div>
        </AdminLayout>
    );
}
