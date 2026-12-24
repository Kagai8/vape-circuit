import { Alert } from '@/components/ui/alert';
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
import { Boxes, ExternalLink, RotateCcw, Save, Search } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

interface BulkVariantRow {
    id: number;
    sku: string;
    product_name: string;
    product_url: string | null;
    variant_name: string;
    is_active: boolean;
    price: number;
    stock: number;
    reserved: number;
    low_stock_threshold: number;
    is_low: boolean;
    is_out: boolean;
}

interface DraftRow {
    price: string;
    stock: string;
    low_stock_threshold: string;
}

interface BulkProductsProps {
    variants: Paginated<BulkVariantRow>;
    filters: { q: string; stock: string };
    counts: { low: number; out: number };
    update_url: string;
}

const stockFilters: Array<{ value: string; label: string }> = [
    { value: '', label: 'All variants' },
    { value: 'low', label: 'Low stock' },
    { value: 'out', label: 'Out of stock' },
];

export default function BulkProducts({
    variants,
    filters,
    counts,
    update_url,
}: BulkProductsProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const perPage = perPageParam(variants.per_page);
    const [drafts, setDrafts] = useState<Record<number, DraftRow>>(() =>
        Object.fromEntries(
            variants.data.map((variant) => [
                variant.id,
                {
                    price: String(variant.price),
                    stock: String(variant.stock),
                    low_stock_threshold: String(variant.low_stock_threshold),
                },
            ]),
        ),
    );
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const updatedDraft = (variant: BulkVariantRow, patch: Partial<DraftRow>) =>
        setDrafts((current) => ({
            ...current,
            [variant.id]: {
                ...(current[variant.id] ?? {
                    price: String(variant.price),
                    stock: String(variant.stock),
                    low_stock_threshold: String(variant.low_stock_threshold),
                }),
                ...patch,
            },
        }));

    const changedIds = useMemo(
        () =>
            variants.data
                .filter((variant) => {
                    const draft = drafts[variant.id];
                    if (!draft) {
                        return false;
                    }
                    return (
                        Number(draft.price) !== Number(variant.price) ||
                        Number(draft.stock) !== Number(variant.stock) ||
                        Number(draft.low_stock_threshold) !==
                            Number(variant.low_stock_threshold)
                    );
                })
                .map((variant) => variant.id),
        [drafts, variants.data],
    );

    const applyFilters = (
        next: { q?: string; stock?: string } = {},
        event?: FormEvent,
    ) => {
        event?.preventDefault();
        const params: Record<string, string> = {};
        const nextQ = (next.q ?? q).trim();
        const nextStock = next.stock ?? filters.stock;

        if (nextQ !== '') {
            params.q = nextQ;
        }
        if (nextStock !== '') {
            params.stock = nextStock;
        }
        if (perPage !== null) {
            params.per_page = perPage;
        }

        router.get('/admin/products/bulk', params, {
            preserveState: false,
            preserveScroll: true,
            replace: true,
        });
    };

    const save = () => {
        if (changedIds.length === 0) {
            return;
        }

        const payload = changedIds.map((id) => {
            const draft = drafts[id];

            return {
                id,
                price: Number(draft.price),
                stock: Number(draft.stock),
                low_stock_threshold:
                    draft.low_stock_threshold.trim() === ''
                        ? null
                        : Number(draft.low_stock_threshold),
            };
        });

        setSaving(true);
        setError(null);
        router.put(
            update_url,
            { variants: payload },
            {
                preserveScroll: true,
                onError: (errors) => {
                    setError(
                        Object.values(errors).find(Boolean) ??
                            'Could not save changes.',
                    );
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const resetDrafts = () => {
        setDrafts(
            Object.fromEntries(
                variants.data.map((variant) => [
                    variant.id,
                    {
                        price: String(variant.price),
                        stock: String(variant.stock),
                        low_stock_threshold: String(
                            variant.low_stock_threshold,
                        ),
                    },
                ]),
            ),
        );
        setError(null);
    };

    const pageHref = (page: number) => {
        const params = new URLSearchParams();
        if (filters.q) {
            params.set('q', filters.q);
        }
        if (filters.stock) {
            params.set('stock', filters.stock);
        }
        if (page > 1) {
            params.set('page', String(page));
        }
        const query = params.toString();
        return `/admin/products/bulk${query ? `?${query}` : ''}`;
    };

    return (
        <AdminLayout
            title="Bulk price & stock"
            description="Update prices, stock levels and reorder thresholds for many variants at once."
            active="catalogue"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Link
                        href="/admin/products"
                        className="text-sm font-semibold text-ink-soft hover:text-electric-600"
                    >
                        ← Back to products
                    </Link>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            asChild
                            size="sm"
                            variant={
                                filters.stock === 'low' ? 'primary' : 'outline'
                            }
                        >
                            <Link href="/admin/products/bulk?stock=low">
                                Low stock ({counts.low})
                            </Link>
                        </Button>
                        <Button
                            asChild
                            size="sm"
                            variant={
                                filters.stock === 'out' ? 'primary' : 'outline'
                            }
                        >
                            <Link href="/admin/products/bulk?stock=out">
                                Out of stock ({counts.out})
                            </Link>
                        </Button>
                    </div>
                </div>

                <form
                    onSubmit={(event) => applyFilters({}, event)}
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
                            placeholder="Search product, variant or SKU"
                            aria-label="Search variants"
                            className="pl-10"
                        />
                    </div>
                    <select
                        aria-label="Filter by stock state"
                        value={filters.stock}
                        onChange={(event) =>
                            applyFilters({ q, stock: event.target.value })
                        }
                        className="h-11 rounded-xl border border-line-strong bg-surface px-3 text-sm text-ink focus:border-electric-500 focus:ring-2 focus:ring-electric-500/20 focus:outline-none"
                    >
                        {stockFilters.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" size="sm" variant="secondary">
                        Search
                    </Button>
                    {(filters.q !== '' || filters.stock !== '') && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                setQ('');
                                router.get(
                                    '/admin/products/bulk',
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

                {error && <Alert variant="danger">{error}</Alert>}

                <div
                    className={`sticky top-16 z-20 flex flex-wrap items-center justify-between gap-3 rounded-2xl border px-4 py-3 shadow-sm ${
                        changedIds.length > 0
                            ? 'border-electric-200 bg-electric-50/90 text-navy-900'
                            : 'border-line bg-surface text-muted'
                    }`}
                >
                    <p className="text-sm font-medium">
                        {changedIds.length === 0
                            ? 'Edit any price, stock or threshold below — nothing changed yet.'
                            : `${changedIds.length} variant${changedIds.length === 1 ? '' : 's'} changed and not saved yet.`}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {changedIds.length > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={resetDrafts}
                                disabled={saving}
                            >
                                <RotateCcw aria-hidden="true" />
                                Discard
                            </Button>
                        )}
                        <Button
                            type="button"
                            size="sm"
                            onClick={save}
                            disabled={changedIds.length === 0 || saving}
                        >
                            <Save aria-hidden="true" />
                            {saving
                                ? 'Saving…'
                                : `Save ${changedIds.length || ''} change${changedIds.length === 1 ? '' : 's'}`.trim()}
                        </Button>
                    </div>
                </div>

                {variants.data.length === 0 ? (
                    <EmptyState
                        icon={Boxes}
                        title="No variants match"
                        description="Try a different search or stock filter."
                    />
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-3 lg:hidden">
                            {variants.data.map((variant) => {
                                const draft = drafts[variant.id];
                                const changed = changedIds.includes(variant.id);

                                return (
                                    <Card
                                        key={variant.id}
                                        className={
                                            changed
                                                ? 'border-electric-300 p-4'
                                                : 'p-4'
                                        }
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="text-sm font-semibold text-ink">
                                                    {variant.product_name}
                                                </p>
                                                <p className="text-xs text-muted">
                                                    {variant.variant_name} ·{' '}
                                                    <span className="font-mono">
                                                        {variant.sku}
                                                    </span>
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 flex-wrap justify-end gap-1">
                                                {!variant.is_active && (
                                                    <Badge variant="soft">
                                                        Inactive
                                                    </Badge>
                                                )}
                                                {variant.is_out ? (
                                                    <Badge variant="danger">
                                                        Out
                                                    </Badge>
                                                ) : variant.is_low ? (
                                                    <Badge variant="warning">
                                                        Low
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="success">
                                                        OK
                                                    </Badge>
                                                )}
                                            </div>
                                        </div>
                                        <p className="mt-2 text-xs text-muted">
                                            Reserved on unpaid orders:{' '}
                                            <span className="font-semibold text-ink">
                                                {variant.reserved}
                                            </span>
                                        </p>
                                        <div className="mt-3 grid grid-cols-3 gap-2">
                                            <label className="grid grid-cols-1 gap-1 text-[11px] font-semibold text-muted uppercase">
                                                Price (KES)
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    value={draft?.price ?? ''}
                                                    onChange={(event) =>
                                                        updatedDraft(variant, {
                                                            price: event.target
                                                                .value,
                                                        })
                                                    }
                                                    className="h-10 px-2.5 text-sm"
                                                />
                                            </label>
                                            <label className="grid grid-cols-1 gap-1 text-[11px] font-semibold text-muted uppercase">
                                                Stock
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="1"
                                                    value={draft?.stock ?? ''}
                                                    onChange={(event) =>
                                                        updatedDraft(variant, {
                                                            stock: event.target
                                                                .value,
                                                        })
                                                    }
                                                    className="h-10 px-2.5 text-sm"
                                                />
                                            </label>
                                            <label className="grid grid-cols-1 gap-1 text-[11px] font-semibold text-muted uppercase">
                                                Low at
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="1"
                                                    value={
                                                        draft?.low_stock_threshold ??
                                                        ''
                                                    }
                                                    onChange={(event) =>
                                                        updatedDraft(variant, {
                                                            low_stock_threshold:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                    className="h-10 px-2.5 text-sm"
                                                />
                                            </label>
                                        </div>
                                        {variant.product_url && (
                                            <Link
                                                href={variant.product_url}
                                                className="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-electric-600 hover:underline"
                                            >
                                                Edit product
                                                <ExternalLink
                                                    aria-hidden="true"
                                                    className="size-3"
                                                />
                                            </Link>
                                        )}
                                    </Card>
                                );
                            })}
                        </div>

                        <div className="hidden lg:block">
                            <Card className="overflow-hidden">
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow className="hover:bg-transparent">
                                                <TableHead className="pr-3 pl-5">
                                                    Variant
                                                </TableHead>
                                                <TableHead className="px-3">
                                                    Price (KES)
                                                </TableHead>
                                                <TableHead className="px-3">
                                                    Stock
                                                </TableHead>
                                                <TableHead className="px-3">
                                                    Reserved
                                                </TableHead>
                                                <TableHead className="px-3">
                                                    Low at
                                                </TableHead>
                                                <TableHead className="pr-5 pl-3 text-right">
                                                    Status
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {variants.data.map((variant) => {
                                                const draft =
                                                    drafts[variant.id];
                                                const changed =
                                                    changedIds.includes(
                                                        variant.id,
                                                    );

                                                return (
                                                    <TableRow
                                                        key={variant.id}
                                                        className={
                                                            changed
                                                                ? 'bg-electric-50/60'
                                                                : undefined
                                                        }
                                                    >
                                                        <TableCell className="pr-3 pl-5">
                                                            <p className="text-[13px] font-semibold text-ink">
                                                                {
                                                                    variant.product_name
                                                                }
                                                            </p>
                                                            <p className="text-xs text-muted">
                                                                {
                                                                    variant.variant_name
                                                                }{' '}
                                                                ·{' '}
                                                                <span className="font-mono">
                                                                    {
                                                                        variant.sku
                                                                    }
                                                                </span>
                                                            </p>
                                                            {variant.product_url && (
                                                                <Link
                                                                    href={
                                                                        variant.product_url
                                                                    }
                                                                    className="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold text-electric-600 hover:underline"
                                                                >
                                                                    Edit product
                                                                    <ExternalLink
                                                                        aria-hidden="true"
                                                                        className="size-3"
                                                                    />
                                                                </Link>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="px-3">
                                                            <Input
                                                                type="number"
                                                                min="0"
                                                                step="0.01"
                                                                aria-label={`Price for ${variant.sku}`}
                                                                value={
                                                                    draft?.price ??
                                                                    ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updatedDraft(
                                                                        variant,
                                                                        {
                                                                            price: event
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                                className="h-10 w-28 px-2.5 text-sm"
                                                            />
                                                        </TableCell>
                                                        <TableCell className="px-3">
                                                            <Input
                                                                type="number"
                                                                min="0"
                                                                step="1"
                                                                aria-label={`Stock for ${variant.sku}`}
                                                                value={
                                                                    draft?.stock ??
                                                                    ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updatedDraft(
                                                                        variant,
                                                                        {
                                                                            stock: event
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                                className="h-10 w-24 px-2.5 text-sm"
                                                            />
                                                        </TableCell>
                                                        <TableCell className="px-3 text-[13px] text-muted">
                                                            {variant.reserved}
                                                        </TableCell>
                                                        <TableCell className="px-3">
                                                            <Input
                                                                type="number"
                                                                min="0"
                                                                step="1"
                                                                aria-label={`Low stock threshold for ${variant.sku}`}
                                                                value={
                                                                    draft?.low_stock_threshold ??
                                                                    ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updatedDraft(
                                                                        variant,
                                                                        {
                                                                            low_stock_threshold:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                                className="h-10 w-24 px-2.5 text-sm"
                                                            />
                                                        </TableCell>
                                                        <TableCell className="pr-5 pl-3 text-right">
                                                            <div className="flex flex-wrap justify-end gap-1">
                                                                {!variant.is_active && (
                                                                    <Badge variant="soft">
                                                                        Inactive
                                                                    </Badge>
                                                                )}
                                                                {variant.is_out ? (
                                                                    <Badge variant="danger">
                                                                        Out
                                                                    </Badge>
                                                                ) : variant.is_low ? (
                                                                    <Badge variant="warning">
                                                                        Low
                                                                    </Badge>
                                                                ) : (
                                                                    <Badge variant="success">
                                                                        OK
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                </div>
                            </Card>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted">
                            <p>
                                Showing {variants.from}–{variants.to} of{' '}
                                {variants.total} variants · reserved stock
                                reflects unpaid orders holding stock.
                            </p>
                            <Pagination
                                currentPage={variants.current_page}
                                lastPage={variants.last_page}
                                perPage={variants.per_page}
                                total={variants.total}
                                hrefForPage={pageHref}
                            />
                        </div>
                    </>
                )}
            </div>
        </AdminLayout>
    );
}
