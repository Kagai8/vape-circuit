import { ExportMenu } from '@/components/admin/export-menu';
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
import type { Paginated } from '@/types/catalogue';
import { router } from '@inertiajs/react';
import { ChevronDown, ChevronRight, History, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface ActivityRow {
    id: number;
    action: string;
    summary: string;
    subject_type: string | null;
    subject_id: number | null;
    user_name: string;
    user_email: string | null;
    ip_address: string | null;
    properties: Record<string, unknown> | null;
    created_at_label: string | null;
}

interface ActivityIndexProps {
    logs: Paginated<ActivityRow>;
    filters: { q: string; action: string };
    actions: string[];
}

const toneFor = (action: string): BadgeProps['variant'] => {
    if (action.startsWith('products.') || action.startsWith('stock.')) {
        return 'brand';
    }
    if (action.startsWith('settings.')) {
        return 'navy';
    }
    if (
        action.includes('deleted') ||
        action.includes('cancelled') ||
        action.includes('refund')
    ) {
        return 'danger';
    }
    if (action.startsWith('order')) {
        return 'warning';
    }
    return 'soft';
};

function Properties({
    properties,
}: {
    properties: Record<string, unknown> | null;
}) {
    const [open, setOpen] = useState(false);

    if (!properties || Object.keys(properties).length === 0) {
        return <span className="text-xs text-muted">—</span>;
    }

    return (
        <div>
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                className="inline-flex items-center gap-1 text-xs font-semibold text-electric-600 hover:underline"
            >
                {open ? (
                    <ChevronDown aria-hidden="true" className="size-3.5" />
                ) : (
                    <ChevronRight aria-hidden="true" className="size-3.5" />
                )}
                {open ? 'Hide details' : 'View details'}
            </button>
            {open && (
                <pre className="mt-2 max-h-56 max-w-full overflow-auto rounded-lg border border-line bg-surface-subtle p-2.5 font-mono text-[11px] leading-relaxed text-ink-soft">
                    {JSON.stringify(properties, null, 2)}
                </pre>
            )}
        </div>
    );
}

export default function ActivityIndex({
    logs,
    filters,
    actions,
}: ActivityIndexProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const perPage = perPageParam(logs.per_page);

    const apply = (
        overrides: { q?: string; action?: string } = {},
        event?: FormEvent,
    ) => {
        event?.preventDefault();
        const nextQ = (overrides.q ?? q).trim();
        const nextAction = overrides.action ?? filters.action;
        const params: Record<string, string> = {};
        if (nextQ !== '') {
            params.q = nextQ;
        }
        if (nextAction !== '') {
            params.action = nextAction;
        }
        if (perPage !== null) {
            params.per_page = perPage;
        }
        router.get('/admin/activity', params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const pageHref = (page: number) => {
        const params = new URLSearchParams();
        if (filters.q) {
            params.set('q', filters.q);
        }
        if (filters.action) {
            params.set('action', filters.action);
        }
        if (page > 1) {
            params.set('page', String(page));
        }
        const query = params.toString();
        return `/admin/activity${query ? `?${query}` : ''}`;
    };

    const hasFilters = filters.q !== '' || filters.action !== '';
    const selectClass =
        'h-11 rounded-xl border border-line-strong bg-surface px-3 text-sm text-ink focus:border-electric-500 focus:ring-2 focus:ring-electric-500/20 focus:outline-none';

    return (
        <AdminLayout
            title="Activity log"
            description="Who changed prices, stock, orders, refunds and settings — filterable audit trail."
            active="activity"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="activity" />
                </div>
                <form
                    onSubmit={(event) => apply({}, event)}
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
                            placeholder="Search summary, person or subject"
                            aria-label="Search activity"
                            className="pl-10"
                        />
                    </div>
                    <select
                        aria-label="Filter by action"
                        value={filters.action}
                        onChange={(event) =>
                            apply({ q, action: event.target.value })
                        }
                        className={`${selectClass} max-w-[220px]`}
                    >
                        <option value="">All actions</option>
                        {actions.map((action) => (
                            <option key={action} value={action}>
                                {action}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" size="sm" variant="secondary">
                        Filter
                    </Button>
                    {hasFilters && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                setQ('');
                                router.get(
                                    '/admin/activity',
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
                    {logs.total === 0 ? (
                        'No activity recorded.'
                    ) : (
                        <>
                            Showing{' '}
                            <span className="font-semibold text-ink">
                                {logs.from}–{logs.to}
                            </span>{' '}
                            of{' '}
                            <span className="font-semibold text-ink">
                                {logs.total}
                            </span>{' '}
                            entries
                        </>
                    )}
                </p>

                {logs.data.length === 0 ? (
                    <EmptyState
                        icon={History}
                        title="No activity matches"
                        description="Try clearing filters or searching for a different action."
                    />
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-3 md:hidden">
                            {logs.data.map((log) => (
                                <Card key={log.id} className="p-4">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge variant={toneFor(log.action)}>
                                            {log.action}
                                        </Badge>
                                        <span className="ml-auto text-[11px] text-muted">
                                            {log.created_at_label ?? '—'}
                                        </span>
                                    </div>
                                    <p className="mt-2 text-sm font-medium text-ink">
                                        {log.summary}
                                    </p>
                                    <p className="mt-1 text-xs text-muted">
                                        {log.user_name}
                                        {log.user_email
                                            ? ` · ${log.user_email}`
                                            : ''}
                                    </p>
                                    {log.subject_type && (
                                        <p className="mt-1 font-mono text-[11px] text-muted">
                                            {log.subject_type}
                                            {log.subject_id
                                                ? ` #${log.subject_id}`
                                                : ''}
                                        </p>
                                    )}
                                    <div className="mt-2">
                                        <Properties
                                            properties={log.properties}
                                        />
                                    </div>
                                </Card>
                            ))}
                        </div>

                        <div className="hidden md:block">
                            <Card className="overflow-hidden">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="hover:bg-transparent">
                                            <TableHead className="pr-3 pl-5">
                                                When
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Action
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Summary
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Who
                                            </TableHead>
                                            <TableHead className="pr-5 pl-3">
                                                Details
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {logs.data.map((log) => (
                                            <TableRow key={log.id}>
                                                <TableCell className="pr-3 pl-5 text-[12px] whitespace-nowrap text-muted">
                                                    {log.created_at_label ??
                                                        '—'}
                                                </TableCell>
                                                <TableCell className="px-3">
                                                    <Badge
                                                        variant={toneFor(
                                                            log.action,
                                                        )}
                                                    >
                                                        {log.action}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="max-w-[260px] px-3">
                                                    <p className="text-[13px] text-ink">
                                                        {log.summary}
                                                    </p>
                                                    {log.subject_type && (
                                                        <p className="mt-0.5 font-mono text-[11px] text-muted">
                                                            {log.subject_type}
                                                            {log.subject_id
                                                                ? ` #${log.subject_id}`
                                                                : ''}
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell className="px-3">
                                                    <p className="text-[13px] text-ink">
                                                        {log.user_name}
                                                    </p>
                                                    {log.user_email && (
                                                        <p className="text-[11px] text-muted">
                                                            {log.user_email}
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell className="max-w-[260px] pr-5 pl-3">
                                                    <Properties
                                                        properties={
                                                            log.properties
                                                        }
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </Card>
                        </div>

                        <Pagination
                            currentPage={logs.current_page}
                            lastPage={logs.last_page}
                            perPage={logs.per_page}
                            total={logs.total}
                            hrefForPage={pageHref}
                        />
                    </>
                )}
            </div>
        </AdminLayout>
    );
}
