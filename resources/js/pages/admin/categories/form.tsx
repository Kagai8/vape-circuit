import { ProductImage } from '@/components/storefront/product-image';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field } from '@/components/ui/field';
import { FileUpload } from '@/components/ui/file-upload';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import type { ProductImagePayload } from '@/types/catalogue';
import { Link, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';

interface CategoryPayload {
    id: number;
    name: string;
    slug: string;
    parent_id: number | null;
    description: string | null;
    meta_title: string | null;
    meta_description: string | null;
    is_active: boolean;
    position: number;
    url: string;
    image: ProductImagePayload | null;
    has_children: boolean;
    products_count: number;
}

interface ParentOption {
    id: number;
    name: string;
    url: string;
}

interface CategoryFormProps {
    category: CategoryPayload | null;
    parents: ParentOption[];
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-surface-subtle disabled:opacity-70';

export default function CategoryForm({ category, parents }: CategoryFormProps) {
    const [clientError, setClientError] = useState<string | null>(null);

    const form = useForm<{
        name: string;
        slug: string;
        parent_id: string;
        description: string;
        meta_title: string;
        meta_description: string;
        is_active: boolean;
        remove_image: boolean;
        image: File | null;
    }>({
        name: category?.name ?? '',
        slug: category?.slug ?? '',
        parent_id:
            category?.parent_id != null ? String(category.parent_id) : '',
        description: category?.description ?? '',
        meta_title: category?.meta_title ?? '',
        meta_description: category?.meta_description ?? '',
        is_active: category?.is_active ?? true,
        remove_image: false,
        image: null,
    });

    const selectedImage = form.data.image;
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);

    useEffect(() => {
        if (selectedImage === null) {
            setPreviewUrl(null);

            return;
        }

        const objectUrl = URL.createObjectURL(selectedImage);
        setPreviewUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [selectedImage]);

    const errors = form.errors as Record<string, string | undefined>;
    const errorSummary = Array.from(
        new Set(
            Object.values(errors).filter((message): message is string =>
                Boolean(message),
            ),
        ),
    );

    const parentLocked = category?.has_children ?? false;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setClientError(null);

        if (form.data.name.trim() === '') {
            setClientError('Give the category a name before saving.');

            return;
        }

        if (category !== null) {
            form.transform((data) => ({ ...data, _method: 'put' }));
            form.post(`/admin/categories/${category.id}`, {
                forceFormData: true,
                preserveScroll: true,
            });

            return;
        }

        form.post('/admin/categories', {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const hasCurrentImage = category?.image != null && form.data.image === null;

    return (
        <AdminLayout
            title={category !== null ? `Edit ${category.name}` : 'New category'}
            description={
                category !== null
                    ? 'Update this category’s copy, placement, image and SEO fields.'
                    : 'Create a top-level category, or nest it under an existing root.'
            }
            active="catalogue"
        >
            <form onSubmit={submit} className="grid grid-cols-1 gap-5">
                {(clientError !== null || errorSummary.length > 0) && (
                    <Alert
                        variant="danger"
                        title="Please fix the following before saving"
                    >
                        {clientError !== null ? (
                            clientError
                        ) : (
                            <ul className="mt-1 list-disc space-y-1 pl-5">
                                {errorSummary.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        )}
                    </Alert>
                )}

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_340px] xl:items-start">
                    <div className="grid grid-cols-1 gap-5">
                        <Card>
                            <CardHeader>
                                <CardTitle>Category details</CardTitle>
                                <CardDescription>
                                    The name and description shown on the
                                    category page and catalogue filters.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Name"
                                        htmlFor="category-name"
                                        required
                                        error={errors.name}
                                    >
                                        <Input
                                            id="category-name"
                                            value={form.data.name}
                                            maxLength={120}
                                            placeholder="e.g. Pod Devices"
                                            onChange={(event) =>
                                                form.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Slug"
                                        htmlFor="category-slug"
                                        optional
                                        error={errors.slug}
                                        hint={
                                            category !== null
                                                ? 'Leave as-is to keep the current URL.'
                                                : 'Leave blank to generate from the name.'
                                        }
                                    >
                                        <Input
                                            id="category-slug"
                                            value={form.data.slug}
                                            maxLength={140}
                                            placeholder="pod-devices"
                                            onChange={(event) =>
                                                form.setData(
                                                    'slug',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>

                                <Field
                                    label="Parent category"
                                    htmlFor="category-parent"
                                    optional
                                    error={errors.parent_id}
                                    hint={
                                        parentLocked
                                            ? 'This category has subcategories, so it must stay top-level. Move or delete its subcategories first.'
                                            : 'Leave as top-level, or nest one level deep under a root category.'
                                    }
                                >
                                    <select
                                        id="category-parent"
                                        className={selectClass}
                                        disabled={parentLocked}
                                        value={
                                            parentLocked
                                                ? ''
                                                : form.data.parent_id
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'parent_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            Top-level category
                                        </option>
                                        {parents.map((parent) => (
                                            <option
                                                key={parent.id}
                                                value={String(parent.id)}
                                            >
                                                {parent.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>

                                <Field
                                    label="Description"
                                    htmlFor="category-description"
                                    optional
                                    error={errors.description}
                                    hint="Shown at the top of the category page. A sentence or two works best."
                                >
                                    <Textarea
                                        id="category-description"
                                        rows={4}
                                        value={form.data.description}
                                        maxLength={2000}
                                        onChange={(event) =>
                                            form.setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>

                                {category !== null && (
                                    <div className="rounded-xl border border-line bg-surface-subtle/40 px-3.5 py-3 text-xs leading-relaxed text-muted">
                                        Storefront path:{' '}
                                        <span className="font-mono text-ink-soft">
                                            {category.url}
                                        </span>{' '}
                                        · {category.products_count}{' '}
                                        {category.products_count === 1
                                            ? 'product'
                                            : 'products'}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Category image</CardTitle>
                                <CardDescription>
                                    Used on category tiles, the shop header and
                                    link previews. JPG, PNG or WebP up to 5 MB;
                                    WebP and JPEG derivatives are generated
                                    automatically.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                {selectedImage !== null &&
                                    previewUrl !== null && (
                                        <div className="flex flex-wrap items-center gap-4 rounded-2xl border border-line bg-surface-subtle/50 p-3">
                                            <div className="aspect-[4/3] w-40 shrink-0 overflow-hidden rounded-xl border border-line bg-surface-subtle">
                                                <img
                                                    src={previewUrl}
                                                    alt={`Preview of ${selectedImage.name}`}
                                                    className="block h-full w-full object-cover"
                                                />
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm font-semibold text-ink">
                                                    New image preview
                                                </p>
                                                <p className="mt-0.5 truncate text-xs text-muted">
                                                    {selectedImage.name}
                                                </p>
                                                <p className="mt-1 text-xs leading-relaxed text-muted">
                                                    Save the category to{' '}
                                                    {hasCurrentImage
                                                        ? 'replace the current image with this one.'
                                                        : 'use this image.'}
                                                </p>
                                            </div>
                                        </div>
                                    )}

                                {hasCurrentImage && category?.image && (
                                    <div className="flex flex-wrap items-center gap-4 rounded-2xl border border-line bg-surface-subtle/50 p-3">
                                        <div className="aspect-[4/3] w-32 shrink-0 overflow-hidden rounded-xl border border-line bg-surface-subtle">
                                            <ProductImage
                                                image={category.image}
                                                sizes="160px"
                                                className="block h-full w-full [&_img]:h-full [&_img]:w-full [&_img]:object-cover"
                                            />
                                        </div>
                                        <p className="min-w-0 flex-1 text-xs leading-relaxed text-muted">
                                            Current image.{' '}
                                            {selectedImage === null
                                                ? 'Upload a new file to replace it, or tick the box below to remove it.'
                                                : 'It stays live until you save the new image above.'}
                                        </p>
                                    </div>
                                )}

                                <FileUpload
                                    label="Drop an image here, or browse"
                                    hint="JPG, PNG or WebP · up to 5 MB"
                                    accept="image/jpeg,image/png,image/webp"
                                    files={
                                        form.data.image ? [form.data.image] : []
                                    }
                                    onChange={(files) =>
                                        form.setData('image', files[0] ?? null)
                                    }
                                    error={form.errors.image}
                                />

                                {hasCurrentImage && (
                                    <label className="flex items-center gap-2.5 text-sm text-ink-soft">
                                        <Checkbox
                                            checked={form.data.remove_image}
                                            onCheckedChange={(checked) =>
                                                form.setData(
                                                    'remove_image',
                                                    checked === true,
                                                )
                                            }
                                        />
                                        Remove the current image
                                    </label>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="grid grid-cols-1 gap-5">
                        <Card>
                            <CardHeader>
                                <CardTitle>Visibility</CardTitle>
                                <CardDescription>
                                    Hidden categories and their products are
                                    excluded from the shop.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                <label className="flex items-start gap-2.5 text-sm text-ink-soft">
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={form.data.is_active}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'is_active',
                                                checked === true,
                                            )
                                        }
                                    />
                                    <span>
                                        <span className="block font-medium text-ink">
                                            Active
                                        </span>
                                        <span className="mt-0.5 block text-xs leading-relaxed text-muted">
                                            Visible in the shop navigation and
                                            catalogue.
                                        </span>
                                    </span>
                                </label>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Search and social</CardTitle>
                                <CardDescription>
                                    Controls how this category appears in Google
                                    results and when its link is shared on
                                    WhatsApp, Facebook or X. Leave both blank to
                                    use the category name and description
                                    automatically.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                <Field
                                    label="Meta title"
                                    htmlFor="category-meta-title"
                                    optional
                                    error={errors.meta_title}
                                    hint={`${form.data.meta_title.length} / 60 recommended characters. Defaults to the category name.`}
                                >
                                    <Input
                                        id="category-meta-title"
                                        value={form.data.meta_title}
                                        maxLength={255}
                                        onChange={(event) =>
                                            form.setData(
                                                'meta_title',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Meta description"
                                    htmlFor="category-meta-description"
                                    optional
                                    error={errors.meta_description}
                                    hint={`${form.data.meta_description.length} / 160 recommended characters.`}
                                >
                                    <Textarea
                                        id="category-meta-description"
                                        rows={3}
                                        value={form.data.meta_description}
                                        maxLength={500}
                                        onChange={(event) =>
                                            form.setData(
                                                'meta_description',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="grid grid-cols-1 gap-3 pt-5 sm:pt-6">
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'Saving…'
                                        : category !== null
                                          ? 'Save category'
                                          : 'Create category'}
                                </Button>
                                <div className="flex flex-wrap gap-2.5">
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="flex-1"
                                    >
                                        <Link href="/admin/categories">
                                            Back to categories
                                        </Link>
                                    </Button>
                                    {category !== null && (
                                        <Button
                                            asChild
                                            variant="ghost"
                                            size="sm"
                                            className="flex-1"
                                        >
                                            <Link href={category.url}>
                                                View on storefront
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </form>
        </AdminLayout>
    );
}
