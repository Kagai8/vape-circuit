import { confirmAction } from '@/components/admin/confirm-dialog';
import { ExportMenu } from '@/components/admin/export-menu';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Pagination } from '@/components/ui/pagination';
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
import { Pencil, Plus, SlidersHorizontal, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface AttributeRow {
    id: number;
    name: string;
    slug: string;
    type: string;
    unit: string | null;
    is_filterable: boolean;
    position: number;
    values_count: number;
    is_product_count: number;
}

interface AttributesIndexProps {
    attributes: Paginated<AttributeRow>;
}

const typeVariant: Record<string, 'brand' | 'soft' | 'outline'> = {
    text: 'brand',
    number: 'soft',
    boolean: 'outline',
};

export default function AttributesIndex({ attributes }: AttributesIndexProps) {
    const [actionError, setActionError] = useState<string | null>(null);

    const remove = async (attribute: AttributeRow) => {
        const confirmed = await confirmAction({
            title: 'Delete this attribute?',
            description: `Delete “${attribute.name}”? This cannot be undone.`,
            confirmLabel: 'Delete attribute',
        });

        if (!confirmed) {
            return;
        }

        setActionError(null);
        router.delete(`/admin/attributes/${attribute.id}`, {
            preserveScroll: true,
            onError: (errors) =>
                setActionError(
                    errors.attribute ??
                        Object.values(errors)[0] ??
                        'Could not delete this attribute.',
                ),
        });
    };

    return (
        <AdminLayout
            title="Attributes"
            description="Typed product specs such as brand, flavour, nicotine strength or battery capacity. Text and list attributes become storefront filters."
            active="catalogue"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="attributes" />
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted">
                        {attributes.total}{' '}
                        {attributes.total === 1 ? 'attribute' : 'attributes'}.
                        Brand and Flavour ship by default.
                    </p>
                    <Button asChild>
                        <Link href="/admin/attributes/create">
                            <Plus aria-hidden="true" />
                            New attribute
                        </Link>
                    </Button>
                </div>

                {actionError !== null && (
                    <Alert variant="danger" title="That did not work">
                        {actionError}
                    </Alert>
                )}

                {attributes.data.length === 0 ? (
                    <EmptyState
                        icon={SlidersHorizontal}
                        title="No attributes yet"
                        description="Attributes describe products in a structured way, and filterable attributes power the shop sidebar filters."
                        action={
                            <Button asChild>
                                <Link href="/admin/attributes/create">
                                    <Plus aria-hidden="true" />
                                    New attribute
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <>
                        <Card className="overflow-hidden">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Attribute</TableHead>
                                        <TableHead>Type</TableHead>
                                        <TableHead className="hidden sm:table-cell">
                                            Unit
                                        </TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            Filterable
                                        </TableHead>
                                        <TableHead className="hidden lg:table-cell">
                                            Products
                                        </TableHead>
                                        <TableHead className="hidden lg:table-cell">
                                            Position
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {attributes.data.map((attribute) => (
                                        <TableRow key={attribute.id}>
                                            <TableCell>
                                                <p className="font-medium text-ink">
                                                    {attribute.name}
                                                </p>
                                                <p className="font-mono text-[11px] text-muted">
                                                    /{attribute.slug}
                                                    {attribute.values_count >
                                                        0 && (
                                                        <span className="lg:hidden">
                                                            {' '}
                                                            ·{' '}
                                                            {
                                                                attribute.values_count
                                                            }{' '}
                                                            values
                                                        </span>
                                                    )}
                                                </p>
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={
                                                        typeVariant[
                                                            attribute.type
                                                        ] ?? 'soft'
                                                    }
                                                    className="capitalize"
                                                >
                                                    {attribute.type}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="hidden sm:table-cell">
                                                {attribute.unit ?? (
                                                    <span className="text-muted">
                                                        —
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">
                                                <Badge
                                                    variant={
                                                        attribute.is_filterable
                                                            ? 'success'
                                                            : 'soft'
                                                    }
                                                >
                                                    {attribute.is_filterable
                                                        ? 'Yes'
                                                        : 'No'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs lg:table-cell">
                                                {attribute.values_count} values
                                                · {attribute.is_product_count}{' '}
                                                {attribute.is_product_count ===
                                                1
                                                    ? 'product'
                                                    : 'products'}
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs lg:table-cell">
                                                {attribute.position + 1}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center justify-end gap-2">
                                                    <Button
                                                        asChild
                                                        variant="secondary"
                                                        size="sm"
                                                    >
                                                        <Link
                                                            href={`/admin/attributes/${attribute.id}/edit`}
                                                        >
                                                            <Pencil aria-hidden="true" />
                                                            Edit
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-danger-600 hover:bg-danger-50 hover:text-danger-700"
                                                        onClick={() =>
                                                            remove(attribute)
                                                        }
                                                    >
                                                        <Trash2 aria-hidden="true" />
                                                        <span className="hidden sm:inline">
                                                            Delete
                                                        </span>
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </Card>
                        <Pagination
                            currentPage={attributes.current_page}
                            lastPage={attributes.last_page}
                            perPage={attributes.per_page}
                            total={attributes.total}
                            hrefForPage={(page) =>
                                page === 1
                                    ? '/admin/attributes'
                                    : `/admin/attributes?page=${page}`
                            }
                        />
                    </>
                )}
            </div>
        </AdminLayout>
    );
}
