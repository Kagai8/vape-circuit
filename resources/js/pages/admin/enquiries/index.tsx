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
import { Inbox, MailOpen, Search, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface EnquiryRow {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    subject: string;
    status: string;
    status_label: string;
    replies_count: number;
    created_at_label: string | null;
    replied_at_label: string | null;
    url: string;
}

interface EnquiriesIndexProps {
    enquiries: Paginated<EnquiryRow>;
    filters: { q: string; status: string };
    counts: { all: number; new: number; replied: number; closed: number };
}

function statusVariant(
    status: string,
): 'brand' | 'success' | 'soft' | 'warning' {
    switch (status) {
        case 'new':
            return 'warning';
        case 'replied':
            return 'success';
        case 'closed':
            return 'soft';
        default:
            return 'brand';
    }
}

export default function EnquiriesIndex({
    enquiries,
    filters,
    counts,
}: EnquiriesIndexProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const activeStatus = filters.status ?? '';
    const perPage = perPageParam(enquiries.per_page);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = {};

        if (q.trim() !== '') {
            query.q = q.trim();
        }

        if (activeStatus !== '') {
            query.status = activeStatus;
        }

        if (perPage !== null) {
            query.per_page = perPage;
        }

        router.get('/admin/enquiries', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const statusHref = (status: string) => {
        const query: Record<string, string> = {};

        if (q.trim() !== '') {
            query.q = q.trim();
        }

        if (status !== '') {
            query.status = status;
        }

        if (perPage !== null) {
            query.per_page = perPage;
        }

        return `/admin/enquiries${Object.keys(query).length ? `?${new URLSearchParams(query).toString()}` : ''}`;
    };

    const tabs = [
        { value: '', label: 'All enquiries', count: counts.all },
        { value: 'new', label: 'New', count: counts.new },
        { value: 'replied', label: 'Replied', count: counts.replied },
        { value: 'closed', label: 'Closed', count: counts.closed },
    ];

    return (
        <AdminLayout
            title="Enquiries"
            description="Contact form messages from the storefront. Reply to customers by email and keep track of each conversation."
            active="enquiries"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="enquiries" />
                </div>
                <Card className="p-4">
                    <div className="flex flex-wrap items-center gap-2">
                        {tabs.map((tab) => {
                            const isActive = activeStatus === tab.value;

                            return (
                                <Link
                                    key={tab.value || 'all'}
                                    href={statusHref(tab.value)}
                                    preserveScroll
                                    className={`inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-[13px] font-semibold transition-colors ${
                                        isActive
                                            ? 'bg-ink text-white'
                                            : 'bg-surface-subtle text-muted hover:text-ink'
                                    }`}
                                >
                                    {tab.label}
                                    <span
                                        className={`rounded-full px-1.5 text-[11px] ${
                                            isActive
                                                ? 'bg-white/15 text-white'
                                                : 'bg-white text-muted'
                                        }`}
                                    >
                                        {tab.count}
                                    </span>
                                </Link>
                            );
                        })}
                    </div>
                </Card>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <form
                        onSubmit={apply}
                        className="flex min-w-0 flex-1 items-center gap-2"
                    >
                        <div className="relative min-w-0 flex-1 sm:max-w-sm">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                            />
                            <Input
                                value={q}
                                onChange={(event) => setQ(event.target.value)}
                                placeholder="Search name, email, subject or message"
                                aria-label="Search enquiries"
                                className="pl-10"
                            />
                        </div>
                        <Button type="submit" variant="outline">
                            Search
                        </Button>
                        {(filters.q ?? '') !== '' && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setQ('');
                                    router.get(
                                        '/admin/enquiries',
                                        {
                                            ...(activeStatus
                                                ? { status: activeStatus }
                                                : {}),
                                            ...(perPage !== null
                                                ? { per_page: perPage }
                                                : {}),
                                        },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    );
                                }}
                            >
                                <X aria-hidden="true" />
                                Clear
                            </Button>
                        )}
                    </form>
                </div>

                {enquiries.data.length === 0 ? (
                    <EmptyState
                        icon={Inbox}
                        title={
                            filters.q || activeStatus
                                ? 'No enquiries match these filters'
                                : 'No enquiries yet'
                        }
                        description={
                            filters.q || activeStatus
                                ? 'Try a different search term or status tab.'
                                : 'Messages sent through the contact form will appear here.'
                        }
                    />
                ) : (
                    <Card className="overflow-hidden p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>From</TableHead>
                                    <TableHead>Subject</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Received</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {enquiries.data.map((enquiry) => (
                                    <TableRow key={enquiry.id}>
                                        <TableCell>
                                            <div className="grid grid-cols-1 gap-0.5">
                                                <span className="font-semibold text-ink">
                                                    {enquiry.name}
                                                </span>
                                                <span className="text-[12.5px] text-muted">
                                                    {enquiry.email}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Link
                                                href={enquiry.url}
                                                className="font-medium text-ink hover:text-electric-600"
                                            >
                                                {enquiry.subject}
                                            </Link>
                                            {enquiry.replies_count > 0 && (
                                                <p className="text-[12.5px] text-muted">
                                                    {enquiry.replies_count}{' '}
                                                    {enquiry.replies_count === 1
                                                        ? 'reply'
                                                        : 'replies'}{' '}
                                                    sent
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={statusVariant(
                                                    enquiry.status,
                                                )}
                                            >
                                                {enquiry.status_label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <span className="text-[13px] whitespace-nowrap text-muted">
                                                {enquiry.created_at_label ??
                                                    '—'}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={enquiry.url}>
                                                    <MailOpen aria-hidden="true" />
                                                    Open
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
                    currentPage={enquiries.current_page}
                    lastPage={enquiries.last_page}
                    perPage={enquiries.per_page}
                    total={enquiries.total}
                    hrefForPage={(page) => {
                        const query: Record<string, string> = {
                            page: String(page),
                        };

                        if (filters.q) {
                            query.q = filters.q;
                        }

                        if (filters.status) {
                            query.status = filters.status;
                        }

                        return `/admin/enquiries?${new URLSearchParams(query).toString()}`;
                    }}
                />
            </div>
        </AdminLayout>
    );
}
