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
import {
    ExternalLink,
    Eye,
    FileText,
    Pencil,
    Plus,
    Search,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface AdminPageRow {
    id: number;
    title: string;
    slug: string;
    url: string;
    is_published: boolean;
    is_live: boolean;
    show_in_header: boolean;
    show_in_footer: boolean;
    published_at_label: string | null;
    updated_at_label: string | null;
    edit_url: string;
}

interface PagesIndexProps {
    pages: Paginated<AdminPageRow>;
    filters: { q: string };
}

export default function PagesIndex({ pages, filters }: PagesIndexProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const perPage = perPageParam(pages.per_page);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = {};

        if (q.trim() !== '') {
            query.q = q.trim();
        }

        if (perPage !== null) {
            query.per_page = perPage;
        }

        router.get('/admin/content/pages', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <AdminLayout
            title="Pages"
            description="Editable storefront pages with sanitized Markdown, SEO fields, publish status and header or footer visibility."
            active="content"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="pages" />
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <form
                        onSubmit={apply}
                        className="flex min-w-0 flex-1 items-center gap-2"
                    >
                        <div className="relative min-w-0 flex-1 sm:max-w-xs">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                            />
                            <Input
                                value={q}
                                onChange={(event) => setQ(event.target.value)}
                                placeholder="Search title or slug"
                                aria-label="Search pages"
                                className="pl-10"
                            />
                        </div>
                        <Button type="submit" size="sm" variant="secondary">
                            Search
                        </Button>
                        {filters.q !== '' && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => {
                                    setQ('');
                                    router.get(
                                        '/admin/content/pages',
                                        perPage !== null
                                            ? { per_page: perPage }
                                            : {},
                                        { replace: true },
                                    );
                                }}
                            >
                                Clear
                            </Button>
                        )}
                    </form>
                    <Button asChild size="sm">
                        <Link href="/admin/content/pages/create">
                            <Plus aria-hidden="true" />
                            New page
                        </Link>
                    </Button>
                </div>

                {pages.data.length === 0 ? (
                    <EmptyState
                        icon={FileText}
                        title="No pages yet"
                        description="Create a page for shipping, returns, about information or anything else customers should be able to read."
                        action={
                            <Button asChild size="sm">
                                <Link href="/admin/content/pages/create">
                                    <Plus aria-hidden="true" />
                                    New page
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="pl-5">Page</TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Visibility
                                    </TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Updated
                                    </TableHead>
                                    <TableHead className="pr-5 text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pages.data.map((page) => (
                                    <TableRow key={page.id}>
                                        <TableCell className="pl-5">
                                            <p className="text-sm font-semibold text-ink">
                                                {page.title}
                                            </p>
                                            <p className="truncate font-mono text-[11px] text-muted">
                                                /pages/{page.slug}
                                            </p>
                                        </TableCell>
                                        <TableCell className="hidden sm:table-cell">
                                            <div className="flex flex-wrap gap-1.5">
                                                {page.show_in_header && (
                                                    <Badge variant="outline">
                                                        Header
                                                    </Badge>
                                                )}
                                                {page.show_in_footer && (
                                                    <Badge variant="outline">
                                                        Footer
                                                    </Badge>
                                                )}
                                                {!page.show_in_header &&
                                                    !page.show_in_footer && (
                                                        <span className="text-[12.5px] text-muted">
                                                            Not linked
                                                        </span>
                                                    )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    page.is_live
                                                        ? 'success'
                                                        : page.is_published
                                                          ? 'warning'
                                                          : 'soft'
                                                }
                                            >
                                                {page.is_live
                                                    ? 'Live'
                                                    : page.is_published
                                                      ? 'Scheduled'
                                                      : 'Draft'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="hidden text-[12.5px] whitespace-nowrap text-muted lg:table-cell">
                                            {page.updated_at_label ?? '—'}
                                        </TableCell>
                                        <TableCell className="pr-5 text-right">
                                            <div className="inline-flex items-center gap-1.5">
                                                <Button
                                                    asChild
                                                    size="icon-sm"
                                                    variant="outline"
                                                    aria-label={`Preview ${page.title} as a draft`}
                                                >
                                                    <a
                                                        href={`/admin/content/pages/${page.id}/preview`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        <Eye aria-hidden="true" />
                                                    </a>
                                                </Button>
                                                {page.is_live && (
                                                    <Button
                                                        asChild
                                                        size="icon-sm"
                                                        variant="outline"
                                                        aria-label={`View ${page.title} on the storefront`}
                                                    >
                                                        <Link href={page.url}>
                                                            <ExternalLink aria-hidden="true" />
                                                        </Link>
                                                    </Button>
                                                )}
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="secondary"
                                                >
                                                    <Link href={page.edit_url}>
                                                        <Pencil aria-hidden="true" />
                                                        Edit
                                                    </Link>
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                )}

                <Pagination
                    currentPage={pages.current_page}
                    lastPage={pages.last_page}
                    perPage={pages.per_page}
                    total={pages.total}
                    hrefForPage={(page) =>
                        pages.links[page]?.url ??
                        `/admin/content/pages?page=${page}`
                    }
                />
            </div>
        </AdminLayout>
    );
}
