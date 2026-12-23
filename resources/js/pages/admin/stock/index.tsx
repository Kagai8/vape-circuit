import { ExportMenu } from '@/components/admin/export-menu';
import { Badge } from '@/components/ui/badge';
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/catalogue';
import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Boxes,
    PackageX,
    History,
    Search,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';

interface StockVariantRow {
    id: number;
    product_name: string;
    product_url: string | null;
    name: string;
    sku: string;
    price_label: string;
    stock: number;
    low_stock_threshold: number;
    is_active: boolean;
    state: 'in' | 'low' | 'out' | 'inactive';
    adjust_url: string;
}

interface StockMovementRow {
    id: number;
    sku: string | null;
    product_name: string | null;
    variant_name: string | null;
    delta: number;
    reason: string;
    reason_label: string;
    note: string | null;
    user_name: string | null;
    created_at_label: string | null;
}

interface StockIndexProps {
    variants: Paginated<StockVariantRow>;
    filters: { q: string; state: string };
    summary: { total: number; low: number; out: number; value_label: string };
    movements: StockMovementRow[];
}

const stateBadge = {
    in: 'success',
    low: 'warning',
    out: 'danger',
    inactive: 'soft',
} as const;

const stateLabel = {
    in: 'In stock',
    low: 'Low stock',
    out: 'Out of stock',
    inactive: 'Inactive',
} as const;

export default function StockIndex({
    variants,
    filters,
    summary,
    movements,
}: StockIndexProps) {
    const { auth } = usePage().props as unknown as {
        auth?: { user?: { permissions: string[] } };
    };
    const canManage =
        auth?.user?.permissions.includes('stock.adjust') ?? false;
    const [q, setQ] = useState(filters.q ?? '');
    const [state, setState] = useState(filters.state ?? '');
    const [adjusting, setAdjusting] = useState<StockVariantRow | null>(null);
    const [mode, setMode] = useState<'delta' | 'set'>('delta');
    const [amount, setAmount] = useState('');
    const [note, setNote] = useState('');
    const [saving, setSaving] = useState(false);

    const applyFilters = (nextState = state) => {
        const query: Record<string, string> = {};
        if (q.trim()) query.q = q.trim();
        if (nextState) query.state = nextState;
        router.get('/admin/stock', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const submitFilters = (event: FormEvent) => {
        event.preventDefault();
        applyFilters();
    };

    const openAdjust = (variant: StockVariantRow) => {
        setMode('delta');
        setAmount('');
        setNote('');
        setAdjusting(variant);
    };

    const submitAdjust = (event: FormEvent) => {
        event.preventDefault();
        if (!adjusting || saving) return;

        const numeric = Number(amount);
        if (!Number.isFinite(numeric) || numeric === 0) {
            toast.error('Enter a non-zero stock change or a new stock level.');
            return;
        }

        const delta =
            mode === 'delta' ? Math.trunc(numeric) : Math.trunc(numeric) - adjusting.stock;

        if (delta === 0) {
            toast.error('That leaves stock unchanged.');
            return;
        }

        setSaving(true);
        router.post(
            adjusting.adjust_url,
            { delta, note: note.trim() || null },
            {
                preserveScroll: true,
                onSuccess: () => setAdjusting(null),
                onError: (errors) =>
                    toast.error(Object.values(errors)[0] ?? 'Stock could not be updated.'),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <AdminLayout
            title="Stock"
            description="Monitor stock across every variant, adjust levels with a full audit trail and catch low stock before it sells out."
            active="catalogue"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Card className="p-4">
                        <p className="flex items-center gap-2 text-xs font-medium text-muted">
                            <Boxes className="size-4 text-electric-600" />
                            Active variants
                        </p>
                        <p className="mt-1 font-display text-2xl font-semibold text-ink">
                            {summary.total}
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="flex items-center gap-2 text-xs font-medium text-muted">
                            <AlertTriangle className="size-4 text-warning-600" />
                            Low stock
                        </p>
                        <p className="mt-1 font-display text-2xl font-semibold text-warning-700">
                            {summary.low}
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="flex items-center gap-2 text-xs font-medium text-muted">
                            <PackageX className="size-4 text-danger-600" />
                            Out of stock
                        </p>
                        <p className="mt-1 font-display text-2xl font-semibold text-danger-700">
                            {summary.out}
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-xs font-medium text-muted">
                            Stock value at selling price
                        </p>
                        <p className="mt-1 font-display text-2xl font-semibold text-ink">
                            {summary.value_label}
                        </p>
                    </Card>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <form
                        onSubmit={submitFilters}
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
                                placeholder="Search product, variant or SKU"
                                aria-label="Search stock"
                                className="pl-10"
                            />
                        </div>
                        <select
                            aria-label="Stock state"
                            value={state}
                            onChange={(event) => {
                                setState(event.target.value);
                                applyFilters(event.target.value);
                            }}
                            className="h-11 rounded-xl border border-line bg-surface px-3.5 text-sm text-ink sm:w-44"
                        >
                            <option value="">All stock</option>
                            <option value="out">Out of stock</option>
                            <option value="low">Low stock</option>
                            <option value="in">Healthy stock</option>
                            <option value="inactive">Inactive variants</option>
                        </select>
                        <Button type="submit" size="sm" variant="secondary">
                            Filter
                        </Button>
                    </form>
                    <ExportMenu table="stock" params={{ q, state }} />
                </div>

                {variants.data.length === 0 ? (
                    <EmptyState
                        icon={Boxes}
                        title="No variants match"
                        description="Try a different search or stock filter. Stock levels are edited here or on each product."
                    />
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-3 md:hidden">
                            {variants.data.map((variant) => (
                                <Card key={variant.id} className="p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            {variant.product_url ? (
                                                <Link
                                                    href={variant.product_url}
                                                    className="text-sm font-semibold text-ink hover:text-electric-600"
                                                >
                                                    {variant.product_name}
                                                </Link>
                                            ) : (
                                                <p className="text-sm font-semibold text-ink">
                                                    {variant.product_name}
                                                </p>
                                            )}
                                            <p className="mt-0.5 text-xs text-muted">
                                                {variant.name} · {variant.sku}
                                            </p>
                                        </div>
                                        <Badge variant={stateBadge[variant.state]}>
                                            {stateLabel[variant.state]}
                                        </Badge>
                                    </div>
                                    <div className="mt-3 flex items-center justify-between gap-3 border-t border-line pt-3">
                                        <div>
                                            <p className="text-lg font-semibold text-ink">
                                                {variant.stock} in stock
                                            </p>
                                            <p className="text-xs text-muted">
                                                Low at {variant.low_stock_threshold} · {variant.price_label}
                                            </p>
                                        </div>
                                        {canManage && variant.is_active && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="secondary"
                                                onClick={() => openAdjust(variant)}
                                            >
                                                Adjust
                                            </Button>
                                        )}
                                    </div>
                                </Card>
                            ))}
                        </div>

                        <div className="hidden md:block">
                            <Card className="overflow-hidden">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="hover:bg-transparent">
                                            <TableHead className="pl-5">Product / variant</TableHead>
                                            <TableHead className="px-3">SKU</TableHead>
                                            <TableHead className="px-3">Price</TableHead>
                                            <TableHead className="px-3">Stock</TableHead>
                                            <TableHead className="px-3">Low at</TableHead>
                                            <TableHead className="px-3">State</TableHead>
                                            <TableHead className="pr-5 pl-3 text-right">Action</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {variants.data.map((variant) => (
                                            <TableRow key={variant.id}>
                                                <TableCell className="pl-5">
                                                    {variant.product_url ? (
                                                        <Link
                                                            href={variant.product_url}
                                                            className="text-[13px] font-semibold text-ink hover:text-electric-600"
                                                        >
                                                            {variant.product_name}
                                                        </Link>
                                                    ) : (
                                                        <span className="text-[13px] font-semibold text-ink">
                                                            {variant.product_name}
                                                        </span>
                                                    )}
                                                    <p className="text-xs text-muted">{variant.name}</p>
                                                </TableCell>
                                                <TableCell className="px-3 font-mono text-xs text-muted">
                                                    {variant.sku}
                                                </TableCell>
                                                <TableCell className="px-3 text-[13px] text-ink">
                                                    {variant.price_label}
                                                </TableCell>
                                                <TableCell className="px-3 text-[13px] font-semibold text-ink">
                                                    {variant.stock}
                                                </TableCell>
                                                <TableCell className="px-3 text-[13px] text-muted">
                                                    {variant.low_stock_threshold}
                                                </TableCell>
                                                <TableCell className="px-3">
                                                    <Badge variant={stateBadge[variant.state]}>
                                                        {stateLabel[variant.state]}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="pr-5 pl-3 text-right">
                                                    {canManage && variant.is_active ? (
                                                        <Button
                                                            type="button"
                                                            size="xs"
                                                            variant="secondary"
                                                            onClick={() => openAdjust(variant)}
                                                        >
                                                            Adjust stock
                                                        </Button>
                                                    ) : (
                                                        <span className="text-xs text-muted">—</span>
                                                    )}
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
                    currentPage={variants.current_page}
                    lastPage={variants.last_page}
                    hrefForPage={(page) =>
                        variants.links[page]?.url ?? `/admin/stock?page=${page}`
                    }
                />

                <Card className="p-4 sm:p-5">
                    <h2 className="flex items-center gap-2 text-base font-semibold text-ink">
                        <History aria-hidden="true" className="size-4 text-electric-600" />
                        Recent stock movements
                    </h2>
                    {movements.length === 0 ? (
                        <p className="mt-2 text-sm text-muted">
                            Stock adjustments and order movements will appear here.
                        </p>
                    ) : (
                        <ul className="mt-3 grid grid-cols-1 gap-2">
                            {movements.map((movement) => (
                                <li
                                    key={movement.id}
                                    className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 text-[13px] last:border-b-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium text-ink">
                                            {movement.product_name ?? 'Product'}
                                            {movement.variant_name ? ` — ${movement.variant_name}` : ''}
                                        </p>
                                        <p className="text-xs text-muted">
                                            {movement.reason_label}
                                            {movement.note ? ` · ${movement.note}` : ''}
                                            {movement.user_name ? ` · ${movement.user_name}` : ''}
                                            {' · '}
                                            {movement.created_at_label ?? ''}
                                        </p>
                                    </div>
                                    <span
                                        className={`font-mono text-xs font-semibold ${
                                            movement.delta >= 0 ? 'text-success-700' : 'text-danger-700'
                                        }`}
                                    >
                                        {movement.delta >= 0 ? '+' : ''}
                                        {movement.delta}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            <Dialog
                open={adjusting !== null}
                onOpenChange={(open) => !open && !saving && setAdjusting(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Adjust stock</DialogTitle>
                        <DialogDescription>
                            {adjusting
                                ? `${adjusting.product_name} — ${adjusting.name} (${adjusting.sku}). Current stock: ${adjusting.stock}.`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitAdjust} className="grid grid-cols-1 gap-4">
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant={mode === 'delta' ? 'primary' : 'outline'}
                                onClick={() => {
                                    setMode('delta');
                                    setAmount('');
                                }}
                            >
                                Add / remove
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant={mode === 'set' ? 'primary' : 'outline'}
                                onClick={() => {
                                    setMode('set');
                                    setAmount(String(adjusting?.stock ?? 0));
                                }}
                            >
                                Set exact level
                            </Button>
                        </div>
                        <Field
                            label={mode === 'delta' ? 'Change (+ receive, − remove)' : 'New stock level'}
                            htmlFor="stock-amount"
                        >
                            <Input
                                id="stock-amount"
                                type="number"
                                value={amount}
                                onChange={(event) => setAmount(event.target.value)}
                                placeholder={mode === 'delta' ? 'e.g. 24 or -3' : 'e.g. 40'}
                                autoFocus
                            />
                        </Field>
                        <Field label="Reason / note (optional)" htmlFor="stock-note">
                            <Textarea
                                id="stock-note"
                                rows={2}
                                value={note}
                                onChange={(event) => setNote(event.target.value)}
                                placeholder="New delivery, stock count correction, damaged items…"
                            />
                        </Field>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={saving}
                                onClick={() => setAdjusting(null)}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={saving}>
                                {saving ? 'Saving…' : 'Save stock change'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
