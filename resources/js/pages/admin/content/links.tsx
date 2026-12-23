import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import AdminLayout from '@/layouts/admin-layout';
import { Link, router } from '@inertiajs/react';
import { ExternalLink, Link2, RefreshCw, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

interface LinkItem {
    source: string;
    label: string;
    href: string;
    status: 'ok' | 'broken' | 'external';
    reason: string;
    source_url: string;
}

interface LinkReport {
    items: LinkItem[];
    counts: { total: number; ok: number; broken: number; external: number };
    checked_at_label: string;
}

interface ContentLinksProps {
    report: LinkReport;
    refresh_url: string;
}

const statusMeta: Record<
    LinkItem['status'],
    { label: string; variant: BadgeProps['variant'] }
> = {
    broken: { label: 'Broken', variant: 'danger' },
    ok: { label: 'OK', variant: 'success' },
    external: { label: 'External', variant: 'soft' },
};

export default function ContentLinks({
    report,
    refresh_url,
}: ContentLinksProps) {
    const [checking, setChecking] = useState(false);

    const refresh = () => {
        setChecking(true);
        router.get(
            refresh_url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setChecking(false),
            },
        );
    };

    const groups: Array<{
        key: LinkItem['status'];
        title: string;
        items: LinkItem[];
    }> = [
        {
            key: 'broken',
            title: 'Broken links',
            items: report.items.filter((item) => item.status === 'broken'),
        },
        {
            key: 'external',
            title: 'External links to verify manually',
            items: report.items.filter((item) => item.status === 'external'),
        },
        {
            key: 'ok',
            title: 'Working internal links',
            items: report.items.filter((item) => item.status === 'ok'),
        },
    ];

    return (
        <AdminLayout
            title="Link checker"
            description="Automatically scans pages, homepage sections, navigation and announcement links for broken targets."
            active="content"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted">
                        Last checked{' '}
                        <span className="font-semibold text-ink">
                            {report.checked_at_label}
                        </span>
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link href="/admin/content">Content overview</Link>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            onClick={refresh}
                            disabled={checking}
                        >
                            <RefreshCw aria-hidden="true" />
                            {checking ? 'Checking…' : 'Run check again'}
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {(
                        [
                            ['Total links', report.counts.total, 'soft'],
                            ['Working', report.counts.ok, 'success'],
                            [
                                'Broken',
                                report.counts.broken,
                                report.counts.broken > 0 ? 'danger' : 'soft',
                            ],
                            ['External', report.counts.external, 'navy'],
                        ] as Array<[string, number, BadgeProps['variant']]>
                    ).map(([label, value, tone]) => (
                        <Card key={label} className="p-4">
                            <p className="text-[11px] font-semibold tracking-wide text-muted uppercase">
                                {label}
                            </p>
                            <p className="mt-1 text-2xl font-bold text-ink">
                                {value}
                            </p>
                            <Badge variant={tone} className="mt-2">
                                {label === 'Broken' && value > 0
                                    ? 'Needs attention'
                                    : label}
                            </Badge>
                        </Card>
                    ))}
                </div>

                {report.items.length === 0 ? (
                    <EmptyState
                        icon={Link2}
                        title="No links to check yet"
                        description="Add links to pages, homepage sections, navigation or the announcement bar and run the checker again."
                    />
                ) : (
                    groups.map((group) =>
                        group.items.length === 0 &&
                        group.key !== 'broken' ? null : (
                            <Card key={group.key}>
                                <CardHeader>
                                    <div className="flex items-center gap-2.5">
                                        <span
                                            className={`flex size-9 items-center justify-center rounded-xl ring-1 ${
                                                group.key === 'broken'
                                                    ? 'bg-danger-50 text-danger-600 ring-danger-100'
                                                    : group.key === 'external'
                                                      ? 'bg-navy-50 text-navy-700 ring-navy-100'
                                                      : 'bg-success-50 text-success-600 ring-success-100'
                                            }`}
                                        >
                                            {group.key === 'broken' ? (
                                                <TriangleAlert
                                                    aria-hidden="true"
                                                    className="size-4.5"
                                                />
                                            ) : (
                                                <Link2
                                                    aria-hidden="true"
                                                    className="size-4.5"
                                                />
                                            )}
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                {group.title}
                                            </CardTitle>
                                            <p className="text-xs text-muted">
                                                {group.items.length} link
                                                {group.items.length === 1
                                                    ? ''
                                                    : 's'}
                                            </p>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {group.items.length === 0 ? (
                                        <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-4 text-center text-sm text-muted">
                                            No broken internal links found.
                                        </p>
                                    ) : (
                                        <ul className="grid grid-cols-1 gap-2.5">
                                            {group.items.map((item, index) => (
                                                <li
                                                    key={`${item.source}-${item.label}-${item.href}-${index}`}
                                                    className="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-line px-3.5 py-3"
                                                >
                                                    <div className="min-w-0">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <Badge
                                                                variant={
                                                                    statusMeta[
                                                                        item
                                                                            .status
                                                                    ].variant
                                                                }
                                                            >
                                                                {
                                                                    statusMeta[
                                                                        item
                                                                            .status
                                                                    ].label
                                                                }
                                                            </Badge>
                                                            <span className="text-[13px] font-semibold text-ink">
                                                                {item.source}
                                                            </span>
                                                        </div>
                                                        <p className="mt-1 text-xs text-muted">
                                                            {item.label} ·{' '}
                                                            {item.reason}
                                                        </p>
                                                        <p className="mt-1 font-mono text-[12px] break-all text-ink-soft">
                                                            {item.href}
                                                        </p>
                                                    </div>
                                                    <Button
                                                        asChild
                                                        size="xs"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={
                                                                item.source_url
                                                            }
                                                        >
                                                            Fix in editor
                                                            <ExternalLink aria-hidden="true" />
                                                        </Link>
                                                    </Button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>
                        ),
                    )
                )}
            </div>
        </AdminLayout>
    );
}
