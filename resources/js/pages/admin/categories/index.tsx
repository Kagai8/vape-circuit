import { confirmAction } from '@/components/admin/confirm-dialog';
import { ExportMenu } from '@/components/admin/export-menu';
import { ProductImage } from '@/components/storefront/product-image';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import AdminLayout from '@/layouts/admin-layout';
import type { ProductImagePayload } from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    FolderTree,
    ImageOff,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';

interface CategoryRowData {
    id: number;
    name: string;
    slug: string;
    url: string;
    description: string | null;
    image: ProductImagePayload | null;
    is_active: boolean;
    position: number;
    products_count: number;
    children_count: number;
    children: CategoryRowData[];
}

interface CategoriesIndexProps {
    categories: CategoryRowData[];
}

type MoveHandler = (
    category: CategoryRowData,
    direction: 'up' | 'down',
) => void;

export default function CategoriesIndex({ categories }: CategoriesIndexProps) {
    const [actionError, setActionError] = useState<string | null>(null);

    const move: MoveHandler = (category, direction) => {
        setActionError(null);
        router.post(
            `/admin/categories/${category.id}/move`,
            { direction },
            {
                preserveScroll: true,
                onError: (errors) =>
                    setActionError(
                        Object.values(errors)[0] ??
                            'Could not reorder categories.',
                    ),
            },
        );
    };

    const remove = async (category: CategoryRowData) => {
        const confirmed = await confirmAction({
            title: 'Delete this category?',
            description: `Delete “${category.name}”? This cannot be undone.`,
            confirmLabel: 'Delete category',
        });

        if (!confirmed) {
            return;
        }

        setActionError(null);
        router.delete(`/admin/categories/${category.id}`, {
            preserveScroll: true,
            onError: (errors) =>
                setActionError(
                    errors.category ??
                        Object.values(errors)[0] ??
                        'Could not delete this category.',
                ),
        });
    };

    return (
        <AdminLayout
            title="Categories"
            description="Organise the catalogue. Roots are top-level shop lanes; each root can hold subcategories."
            active="catalogue"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="categories" />
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted">
                        {categories.length}{' '}
                        {categories.length === 1
                            ? 'top-level category'
                            : 'top-level categories'}
                        . Use the arrows to reorder.
                    </p>
                    <Button asChild>
                        <Link href="/admin/categories/create">
                            <Plus aria-hidden="true" />
                            New category
                        </Link>
                    </Button>
                </div>

                {actionError !== null && (
                    <Alert variant="danger" title="That did not work">
                        {actionError}
                    </Alert>
                )}

                {categories.length === 0 ? (
                    <EmptyState
                        icon={FolderTree}
                        title="No categories yet"
                        description="Categories power the shop lanes, product URLs and filters. Create your first one to start adding products."
                        action={
                            <Button asChild>
                                <Link href="/admin/categories/create">
                                    <Plus aria-hidden="true" />
                                    New category
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid grid-cols-1 gap-4">
                        {categories.map((root, rootIndex) => (
                            <Card key={root.id} className="overflow-hidden">
                                <CategoryRow
                                    category={root}
                                    isChild={false}
                                    canMoveUp={rootIndex > 0}
                                    canMoveDown={
                                        rootIndex < categories.length - 1
                                    }
                                    onMove={move}
                                    onRemove={remove}
                                />
                                {root.children.length > 0 && (
                                    <div className="grid grid-cols-1 gap-2.5 border-t border-line bg-surface-subtle/50 p-3 sm:p-4">
                                        {root.children.map(
                                            (child, childIndex) => (
                                                <CategoryRow
                                                    key={child.id}
                                                    category={child}
                                                    isChild
                                                    canMoveUp={childIndex > 0}
                                                    canMoveDown={
                                                        childIndex <
                                                        root.children.length - 1
                                                    }
                                                    onMove={move}
                                                    onRemove={remove}
                                                />
                                            ),
                                        )}
                                    </div>
                                )}
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}

function CategoryRow({
    category,
    isChild,
    canMoveUp,
    canMoveDown,
    onMove,
    onRemove,
}: {
    category: CategoryRowData;
    isChild: boolean;
    canMoveUp: boolean;
    canMoveDown: boolean;
    onMove: MoveHandler;
    onRemove: (category: CategoryRowData) => void;
}) {
    return (
        <div
            className={
                isChild
                    ? 'grid grid-cols-[76px_minmax(0,1fr)] gap-3 rounded-xl border border-line bg-surface p-3 sm:grid-cols-[96px_minmax(0,1fr)] sm:gap-4 lg:grid-cols-[96px_minmax(0,1fr)_auto] lg:items-start'
                    : 'grid grid-cols-[76px_minmax(0,1fr)] gap-3 p-4 sm:grid-cols-[96px_minmax(0,1fr)] sm:gap-4 sm:p-5 lg:grid-cols-[96px_minmax(0,1fr)_auto] lg:items-start'
            }
        >
            <div className="aspect-[4/3] w-full overflow-hidden rounded-xl border border-line bg-surface-subtle">
                {category.image ? (
                    <ProductImage
                        image={category.image}
                        sizes="120px"
                        className="block h-full w-full [&_img]:h-full [&_img]:w-full [&_img]:object-cover"
                    />
                ) : (
                    <span className="flex h-full w-full items-center justify-center text-muted">
                        <ImageOff aria-hidden="true" className="size-5" />
                    </span>
                )}
            </div>

            <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2">
                    <h3 className="font-display text-base font-semibold text-ink sm:text-lg">
                        {category.name}
                    </h3>
                    <Badge variant={category.is_active ? 'success' : 'soft'}>
                        {category.is_active ? 'Active' : 'Hidden'}
                    </Badge>
                    {isChild && <Badge variant="outline">Subcategory</Badge>}
                </div>
                <p className="mt-1 font-mono text-[11px] break-all text-muted">
                    /{category.slug} ·{' '}
                    <Link
                        href={category.url}
                        className="text-electric-700 hover:underline"
                    >
                        {category.url}
                    </Link>
                </p>
                {category.description && (
                    <p className="mt-1.5 line-clamp-2 text-sm leading-relaxed text-ink-soft">
                        {category.description}
                    </p>
                )}
                <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                    <span>
                        {category.products_count}{' '}
                        {category.products_count === 1 ? 'product' : 'products'}
                    </span>
                    {!isChild && (
                        <span>
                            {category.children_count}{' '}
                            {category.children_count === 1
                                ? 'subcategory'
                                : 'subcategories'}
                        </span>
                    )}
                    <span>Position {category.position + 1}</span>
                </div>
            </div>

            <div className="col-span-2 flex flex-wrap items-center gap-2 lg:col-span-1 lg:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    size="icon-sm"
                    aria-label={`Move ${category.name} up`}
                    disabled={!canMoveUp}
                    onClick={() => onMove(category, 'up')}
                >
                    <ArrowUp aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon-sm"
                    aria-label={`Move ${category.name} down`}
                    disabled={!canMoveDown}
                    onClick={() => onMove(category, 'down')}
                >
                    <ArrowDown aria-hidden="true" />
                </Button>
                <Button asChild variant="secondary" size="sm">
                    <Link href={`/admin/categories/${category.id}/edit`}>
                        <Pencil aria-hidden="true" />
                        Edit
                    </Link>
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="text-danger-600 hover:bg-danger-50 hover:text-danger-700"
                    onClick={() => onRemove(category)}
                >
                    <Trash2 aria-hidden="true" />
                    Delete
                </Button>
            </div>
        </div>
    );
}
