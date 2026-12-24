import { confirmAction } from '@/components/admin/confirm-dialog';
import { ExportMenu } from '@/components/admin/export-menu';
import { ProductImage } from '@/components/storefront/product-image';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import type { Paginated, ProductImagePayload } from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import {
    ExternalLink,
    Eye,
    Package,
    Pencil,
    Plus,
    Search,
    SlidersHorizontal,
    Star,
    Trash2,
    X,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';

interface AdminProductRow {
    id: number;
    name: string;
    slug: string;
    url: string;
    preview_url: string;
    short_description: string | null;
    description: string | null;
    status: string;
    is_featured: boolean;
    category: { id: number; name: string } | null;
    price_label: string;
    variants_count: number;
    variants: Array<{
        id: number;
        name: string | null;
        sku: string;
        price_label: string;
        stock: number;
        is_active: boolean;
    }>;
    has_orders: boolean;
    total_stock: number;
    has_low_stock: boolean;
    has_out_of_stock: boolean;
    image: ProductImagePayload | null;
    updated_at: string | null;
}

interface ProductsIndexProps {
    products: Paginated<AdminProductRow>;
    filters: {
        q: string;
        status: string | null;
        category: number | null;
        stock: string | null;
    };
    categories: Array<{ id: number; label: string; is_active: boolean }>;
    statuses: string[];
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

export default function ProductsIndex({
    products,
    filters,
    categories,
    statuses,
}: ProductsIndexProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [category, setCategory] = useState(
        filters.category != null ? String(filters.category) : '',
    );
    const [stock, setStock] = useState(filters.stock ?? '');
    const perPage = perPageParam(products.per_page);
    const [viewing, setViewing] = useState<AdminProductRow | null>(null);
    const [deletingId, setDeletingId] = useState<number | null>(null);

    const deleteProduct = async (product: AdminProductRow) => {
        if (deletingId !== null) {
            return;
        }

        const confirmed = await confirmAction({
            title: 'Delete this product?',
            description: `Delete “${product.name}”? This cannot be undone. Products with stock or order history can’t be deleted.`,
            confirmLabel: 'Delete product',
        });

        if (!confirmed) {
            return;
        }

        setDeletingId(product.id);
        router.delete(`/admin/products/${product.id}`, {
            preserveScroll: true,
            onSuccess: () =>
                setViewing((current) =>
                    current?.id === product.id ? null : current,
                ),
            onError: (errors) =>
                toast.error(
                    errors.product ??
                        Object.values(errors)[0] ??
                        'Could not delete this product.',
                ),
            onFinish: () => setDeletingId(null),
        });
    };

    const apply = (event?: FormEvent, overrides?: { q?: string }) => {
        event?.preventDefault();
        const nextQ = overrides?.q ?? q;
        const query: Record<string, string> = {};

        if (nextQ.trim() !== '') {
            query.q = nextQ.trim();
        }

        if (status !== '') {
            query.status = status;
        }

        if (category !== '') {
            query.category = category;
        }

        if (stock !== '') {
            query.stock = stock;
        }

        if (perPage !== null) {
            query.per_page = perPage;
        }

        router.get('/admin/products', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const clearSearch = () => {
        setQ('');
        apply(undefined, { q: '' });
    };

    const reset = () => {
        setQ('');
        setStatus('');
        setCategory('');
        setStock('');
        router.get(
            '/admin/products',
            perPage !== null ? { per_page: perPage } : {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const hasFilters =
        filters.q !== '' ||
        filters.status !== null ||
        filters.category !== null ||
        filters.stock !== null;

    return (
        <AdminLayout
            title="Products"
            description="Every product in the catalogue, with its variants, stock and storefront status."
            active="catalogue"
        >
            <div className="grid grid-cols-1 gap-4">
                <Card className="p-4">
                    <form
                        onSubmit={apply}
                        className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,0.8fr)_minmax(0,1fr)_minmax(0,0.8fr)_auto] xl:items-center"
                    >
                        <div className="relative min-w-0 sm:col-span-2 xl:col-span-1">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                            />
                            <Input
                                value={q}
                                onChange={(event) => setQ(event.target.value)}
                                placeholder="Search name, slug or SKU"
                                aria-label="Search products"
                                className="pr-10 pl-10"
                            />
                            {q !== '' && (
                                <button
                                    type="button"
                                    onClick={clearSearch}
                                    aria-label="Clear search"
                                    className="absolute top-1/2 right-2 inline-flex size-7 -translate-y-1/2 items-center justify-center rounded-full text-muted transition-colors hover:bg-surface-muted hover:text-ink"
                                >
                                    <X aria-hidden="true" className="size-4" />
                                </button>
                            )}
                        </div>
                        <label className="sr-only" htmlFor="filter-status">
                            Status
                        </label>
                        <select
                            id="filter-status"
                            value={status}
                            onChange={(event) => setStatus(event.target.value)}
                            className={selectClass}
                        >
                            <option value="">All statuses</option>
                            {statuses.map((value) => (
                                <option key={value} value={value}>
                                    {value === 'published'
                                        ? 'Published'
                                        : 'Draft'}
                                </option>
                            ))}
                        </select>
                        <label className="sr-only" htmlFor="filter-category">
                            Category
                        </label>
                        <select
                            id="filter-category"
                            value={category}
                            onChange={(event) =>
                                setCategory(event.target.value)
                            }
                            className={selectClass}
                        >
                            <option value="">All categories</option>
                            {categories.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.label}
                                    {item.is_active ? '' : ' (hidden)'}
                                </option>
                            ))}
                        </select>
                        <label className="sr-only" htmlFor="filter-stock">
                            Stock level
                        </label>
                        <select
                            id="filter-stock"
                            value={stock}
                            onChange={(event) => setStock(event.target.value)}
                            className={selectClass}
                        >
                            <option value="">All stock levels</option>
                            <option value="low">Low stock</option>
                            <option value="out">Out of stock</option>
                        </select>
                        <div className="flex items-center gap-2 sm:col-span-2 xl:col-span-1">
                            <Button
                                type="submit"
                                size="md"
                                variant="secondary"
                                className="flex-1 xl:flex-none"
                            >
                                Filter
                            </Button>
                            {hasFilters && (
                                <Button
                                    type="button"
                                    size="md"
                                    variant="ghost"
                                    onClick={reset}
                                >
                                    Clear
                                </Button>
                            )}
                        </div>
                    </form>
                </Card>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted">
                        {products.total === 0 ? (
                            'No products found.'
                        ) : (
                            <>
                                Showing{' '}
                                <span className="font-semibold text-ink">
                                    {products.from}–{products.to}
                                </span>{' '}
                                of{' '}
                                <span className="font-semibold text-ink">
                                    {products.total}
                                </span>{' '}
                                products · newest first
                            </>
                        )}
                    </p>

                    <div className="flex flex-wrap items-center gap-2">
                        <ExportMenu table="products" />
                        <Button asChild size="sm" variant="outline">
                            <Link href="/admin/products/bulk">
                                <SlidersHorizontal aria-hidden="true" />
                                Bulk price &amp; stock
                            </Link>
                        </Button>
                        <Button asChild size="sm">
                            <Link href="/admin/products/create">
                                <Plus aria-hidden="true" />
                                New product
                            </Link>
                        </Button>
                    </div>
                </div>

                {products.data.length === 0 ? (
                    <EmptyState
                        icon={Package}
                        title="No products here yet"
                        description="Create a product with variants, or bring a batch in through CSV import."
                        action={
                            <Button asChild size="sm">
                                <Link href="/admin/products/create">
                                    <Plus aria-hidden="true" />
                                    New product
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="pl-5">
                                        Product
                                    </TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Category
                                    </TableHead>
                                    <TableHead>Price</TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Variants
                                    </TableHead>
                                    <TableHead>Stock</TableHead>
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
                                {products.data.map((product) => (
                                    <TableRow key={product.id}>
                                        <TableCell className="pl-5">
                                            <div className="flex items-center gap-3">
                                                <span className="size-12 shrink-0 overflow-hidden rounded-lg border border-line bg-surface-subtle">
                                                    <ProductImage
                                                        image={product.image}
                                                        sizes="48px"
                                                        fallbackAlt={
                                                            product.name
                                                        }
                                                    />
                                                </span>
                                                <div className="min-w-0">
                                                    <p className="flex items-center gap-1.5 text-sm font-semibold text-ink">
                                                        <span className="truncate">
                                                            {product.name}
                                                        </span>
                                                        {product.is_featured && (
                                                            <Star
                                                                aria-label="Featured"
                                                                className="size-3.5 shrink-0 fill-warning-500 text-warning-500"
                                                            />
                                                        )}
                                                    </p>
                                                    <p className="truncate font-mono text-[11px] text-muted">
                                                        /{product.slug}
                                                    </p>
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden text-[13px] md:table-cell">
                                            {product.category?.name ?? '—'}
                                        </TableCell>
                                        <TableCell className="text-[13px] whitespace-nowrap text-ink">
                                            {product.price_label}
                                        </TableCell>
                                        <TableCell className="hidden text-[13px] sm:table-cell">
                                            {product.variants_count}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1">
                                                <Badge
                                                    variant={
                                                        product.has_out_of_stock ||
                                                        product.total_stock <= 0
                                                            ? 'danger'
                                                            : product.has_low_stock
                                                              ? 'warning'
                                                              : 'success'
                                                    }
                                                >
                                                    {product.total_stock > 0
                                                        ? `${product.total_stock} in stock`
                                                        : 'Out of stock'}
                                                </Badge>
                                                {product.total_stock > 0 &&
                                                    product.has_out_of_stock && (
                                                        <Badge variant="danger">
                                                            Some out
                                                        </Badge>
                                                    )}
                                                {product.total_stock > 0 &&
                                                    !product.has_out_of_stock &&
                                                    product.has_low_stock && (
                                                        <Badge variant="warning">
                                                            Low
                                                        </Badge>
                                                    )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    product.status ===
                                                    'published'
                                                        ? 'brand'
                                                        : 'soft'
                                                }
                                                className="capitalize"
                                            >
                                                {product.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="hidden text-[12.5px] whitespace-nowrap text-muted lg:table-cell">
                                            {product.updated_at ?? '—'}
                                        </TableCell>
                                        <TableCell className="pr-5 text-right">
                                            <div className="flex flex-wrap items-center justify-end gap-1.5">
                                                <Button
                                                    type="button"
                                                    size="icon-sm"
                                                    variant="outline"
                                                    aria-label={`View ${product.name} details`}
                                                    onClick={() =>
                                                        setViewing(product)
                                                    }
                                                >
                                                    <Eye aria-hidden="true" />
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="icon-sm"
                                                    variant="outline"
                                                >
                                                    <a
                                                        href={
                                                            product.preview_url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        aria-label={`Preview ${product.name} on website`}
                                                        title="Preview on website"
                                                    >
                                                        <ExternalLink aria-hidden="true" />
                                                    </a>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="secondary"
                                                >
                                                    <Link
                                                        href={`/admin/products/${product.id}/edit`}
                                                    >
                                                        <Pencil aria-hidden="true" />
                                                        Edit
                                                    </Link>
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="icon-sm"
                                                    variant="outline"
                                                    className="border-danger-200 text-danger-700 hover:bg-danger-50 hover:text-danger-700"
                                                    aria-label={`Delete ${product.name}`}
                                                    title="Delete product"
                                                    disabled={
                                                        deletingId ===
                                                        product.id
                                                    }
                                                    onClick={() =>
                                                        deleteProduct(product)
                                                    }
                                                >
                                                    <Trash2 aria-hidden="true" />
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
                    currentPage={products.current_page}
                    lastPage={products.last_page}
                    perPage={products.per_page}
                    total={products.total}
                    hrefForPage={(page) => {
                        const params = new URLSearchParams();
                        if (filters.q) {
                            params.set('q', filters.q);
                        }
                        if (filters.status) {
                            params.set('status', filters.status);
                        }
                        if (filters.category != null) {
                            params.set('category', String(filters.category));
                        }
                        if (filters.stock) {
                            params.set('stock', filters.stock);
                        }
                        if (page > 1) {
                            params.set('page', String(page));
                        }
                        const query = params.toString();
                        return `/admin/products${query ? `?${query}` : ''}`;
                    }}
                />

                <Dialog
                    open={viewing !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setViewing(null);
                        }
                    }}
                >
                    <DialogContent className="max-w-2xl">
                        {viewing && (
                            <>
                                <DialogHeader>
                                    <DialogTitle>{viewing.name}</DialogTitle>
                                    <DialogDescription>
                                        /{viewing.slug} ·{' '}
                                        {viewing.category?.name ??
                                            'Uncategorised'}
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="grid gap-4">
                                    <div className="grid gap-4 sm:grid-cols-[160px_minmax(0,1fr)]">
                                        <span className="aspect-square w-full overflow-hidden rounded-xl border border-line bg-surface-subtle">
                                            <ProductImage
                                                image={viewing.image}
                                                sizes="160px"
                                                fallbackAlt={viewing.name}
                                                className="block h-full w-full [&_img]:h-full [&_img]:w-full [&_img]:object-cover"
                                            />
                                        </span>
                                        <div className="grid content-start gap-3">
                                            <div className="flex flex-wrap gap-1.5">
                                                <Badge
                                                    variant={
                                                        viewing.status ===
                                                        'published'
                                                            ? 'brand'
                                                            : 'soft'
                                                    }
                                                    className="capitalize"
                                                >
                                                    {viewing.status}
                                                </Badge>
                                                {viewing.is_featured && (
                                                    <Badge variant="warning">
                                                        <Star
                                                            aria-hidden="true"
                                                            className="size-3 fill-current"
                                                        />
                                                        Featured
                                                    </Badge>
                                                )}
                                                <Badge
                                                    variant={
                                                        viewing.total_stock <= 0
                                                            ? 'danger'
                                                            : viewing.has_out_of_stock ||
                                                                viewing.has_low_stock
                                                              ? 'warning'
                                                              : 'success'
                                                    }
                                                >
                                                    {viewing.total_stock > 0
                                                        ? `${viewing.total_stock} in stock`
                                                        : 'Out of stock'}
                                                </Badge>
                                            </div>
                                            <dl className="grid grid-cols-2 gap-2 text-sm">
                                                <div>
                                                    <dt className="text-xs text-muted">
                                                        Price
                                                    </dt>
                                                    <dd className="font-semibold text-ink">
                                                        {viewing.price_label}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted">
                                                        Variants
                                                    </dt>
                                                    <dd className="font-semibold text-ink">
                                                        {
                                                            viewing.variants_count
                                                        }
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted">
                                                        Updated
                                                    </dt>
                                                    <dd className="font-semibold text-ink">
                                                        {viewing.updated_at ??
                                                            '—'}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted">
                                                        Orders
                                                    </dt>
                                                    <dd className="font-semibold text-ink">
                                                        {viewing.has_orders
                                                            ? 'Linked'
                                                            : 'None yet'}
                                                    </dd>
                                                </div>
                                            </dl>
                                            {viewing.short_description && (
                                                <p className="text-sm leading-relaxed text-muted">
                                                    {
                                                        viewing.short_description
                                                    }
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    {viewing.description && (
                                        <div className="rounded-xl border border-line bg-surface-subtle/50 px-3.5 py-3">
                                            <h3 className="text-xs font-semibold tracking-wide text-muted uppercase">
                                                Description
                                            </h3>
                                            <p className="mt-1.5 text-sm leading-relaxed whitespace-pre-line text-ink-soft">
                                                {viewing.description}
                                            </p>
                                        </div>
                                    )}

                                    <div>
                                        <h3 className="mb-2 text-sm font-semibold text-ink">
                                            Variants ({viewing.variants.length}
                                            )
                                        </h3>
                                        {viewing.variants.length === 0 ? (
                                            <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-4 text-center text-sm text-muted">
                                                No variants yet.
                                            </p>
                                        ) : (
                                            <div className="overflow-x-auto rounded-xl border border-line">
                                                <Table>
                                                    <TableHeader>
                                                        <TableRow className="hover:bg-transparent">
                                                            <TableHead>
                                                                Variant
                                                            </TableHead>
                                                            <TableHead>
                                                                SKU
                                                            </TableHead>
                                                            <TableHead>
                                                                Price
                                                            </TableHead>
                                                            <TableHead>
                                                                Stock
                                                            </TableHead>
                                                            <TableHead>
                                                                Status
                                                            </TableHead>
                                                        </TableRow>
                                                    </TableHeader>
                                                    <TableBody>
                                                        {viewing.variants.map(
                                                            (variant) => (
                                                                <TableRow
                                                                    key={
                                                                        variant.id
                                                                    }
                                                                >
                                                                    <TableCell className="text-[13px] font-medium text-ink">
                                                                        {variant.name ??
                                                                            'Standard'}
                                                                    </TableCell>
                                                                    <TableCell className="font-mono text-[11.5px] text-muted">
                                                                        {
                                                                            variant.sku
                                                                        }
                                                                    </TableCell>
                                                                    <TableCell className="text-[13px] whitespace-nowrap text-ink">
                                                                        {
                                                                            variant.price_label
                                                                        }
                                                                    </TableCell>
                                                                    <TableCell className="text-[13px] whitespace-nowrap">
                                                                        {
                                                                            variant.stock
                                                                        }
                                                                    </TableCell>
                                                                    <TableCell>
                                                                        <Badge
                                                                            variant={
                                                                                variant.is_active
                                                                                    ? variant.stock >
                                                                                      0
                                                                                        ? 'success'
                                                                                        : 'warning'
                                                                                    : 'soft'
                                                                            }
                                                                        >
                                                                            {variant.is_active
                                                                                ? variant.stock >
                                                                                  0
                                                                                    ? 'Active'
                                                                                    : 'Out of stock'
                                                                                : 'Inactive'}
                                                                        </Badge>
                                                                    </TableCell>
                                                                </TableRow>
                                                            ),
                                                        )}
                                                    </TableBody>
                                                </Table>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="border-danger-200 text-danger-700 hover:bg-danger-50 hover:text-danger-700"
                                        disabled={deletingId === viewing.id}
                                        onClick={() =>
                                            deleteProduct(viewing)
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                        {deletingId === viewing.id
                                            ? 'Deleting…'
                                            : 'Delete product'}
                                    </Button>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={viewing.preview_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <ExternalLink aria-hidden="true" />
                                                Preview on website
                                            </a>
                                        </Button>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="secondary"
                                        >
                                            <Link
                                                href={`/admin/products/${viewing.id}/edit`}
                                            >
                                                <Pencil aria-hidden="true" />
                                                Edit product
                                            </Link>
                                        </Button>
                                    </div>
                                </DialogFooter>
                            </>
                        )}
                    </DialogContent>
                </Dialog>
            </div>
        </AdminLayout>
    );
}
