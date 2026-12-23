import { confirmAction } from '@/components/admin/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Eye,
    EyeOff,
    ImageIcon,
    Plus,
    Save,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';

interface HomepageItemPayload {
    id: number;
    product_id: number | null;
    category_id: number | null;
    product_name: string | null;
    category_name: string | null;
    title: string | null;
    subtitle: string | null;
    body: string | null;
    href: string | null;
    image_url: string | null;
    image_alt: string | null;
    is_active: boolean;
    sort_order: number;
}

interface HomepageSectionPayload {
    id: number;
    type: string;
    type_label: string;
    title: string | null;
    subtitle: string | null;
    body: string | null;
    image_url: string | null;
    image_alt: string | null;
    cta_label: string | null;
    cta_href: string | null;
    secondary_label: string | null;
    secondary_href: string | null;
    note: string | null;
    highlight: string | null;
    limit: number | null;
    is_active: boolean;
    starts_at: string | null;
    ends_at: string | null;
    starts_at_label: string | null;
    ends_at_label: string | null;
    sort_order: number;
    items: HomepageItemPayload[];
}

interface Option {
    id: number;
    label: string;
}

interface HomepageIndexProps {
    sections: HomepageSectionPayload[];
    types: Array<{ value: string; label: string }>;
    productOptions: Option[];
    categoryOptions: Option[];
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

const IMAGE_TYPES = ['hero', 'promotion', 'rich_text'];
const CTA_TYPES = [
    'hero',
    'featured_categories',
    'featured_products',
    'promotion',
    'rich_text',
];
const ITEM_TYPES = ['featured_categories', 'featured_products', 'trust_strip'];

function NewSectionForm({
    types,
}: {
    types: Array<{ value: string; label: string }>;
}) {
    const form = useForm({
        type: 'hero',
        title: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/admin/content/homepage/sections', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('title');
            },
        });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>Add a section</CardTitle>
                <CardDescription>
                    New sections are added at the bottom. You can edit copy,
                    images, items and scheduling after creating one.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={submit}
                    className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] sm:items-end"
                >
                    <Field
                        label="Section type"
                        htmlFor="new-section-type"
                        error={form.errors.type}
                    >
                        <select
                            id="new-section-type"
                            className={selectClass}
                            value={form.data.type}
                            onChange={(event) =>
                                form.setData('type', event.target.value)
                            }
                        >
                            {types.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        label="Title"
                        htmlFor="new-section-title"
                        optional
                        error={form.errors.title}
                    >
                        <Input
                            id="new-section-title"
                            value={form.data.title}
                            placeholder="e.g. Weekend picks"
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                        />
                    </Field>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? (
                            <Spinner />
                        ) : (
                            <Plus aria-hidden="true" />
                        )}
                        Add section
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

function SectionCard({
    section,
    index,
    total,
    productOptions,
    categoryOptions,
}: {
    section: HomepageSectionPayload;
    index: number;
    total: number;
    productOptions: Option[];
    categoryOptions: Option[];
}) {
    const form = useForm({
        type: section.type,
        title: section.title ?? '',
        subtitle: section.subtitle ?? '',
        body: section.body ?? '',
        image_alt: section.image_alt ?? '',
        image: null as File | null,
        remove_image: false,
        cta_label: section.cta_label ?? '',
        cta_href: section.cta_href ?? '',
        secondary_label: section.secondary_label ?? '',
        secondary_href: section.secondary_href ?? '',
        note: section.note ?? '',
        highlight: section.highlight ?? '',
        limit:
            section.limit !== null && section.limit !== undefined
                ? String(section.limit)
                : '',
        is_active: section.is_active,
        starts_at: section.starts_at ?? '',
        ends_at: section.ends_at ?? '',
    });

    const errors = form.errors as Record<string, string | undefined>;
    const showImage = IMAGE_TYPES.includes(form.data.type);
    const showCta = CTA_TYPES.includes(form.data.type);
    const showsItems = ITEM_TYPES.includes(form.data.type);
    const hasExistingImage =
        section.image_url !== null && !form.data.remove_image;
    const previewImage =
        form.data.image !== null
            ? URL.createObjectURL(form.data.image)
            : hasExistingImage
              ? section.image_url
              : null;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            _method: 'put',
            limit: data.limit === '' ? null : data.limit,
        }));
        form.post(`/admin/content/homepage/sections/${section.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('image', 'remove_image');
            },
        });
    };

    const toggleActive = () => {
        router.put(`/admin/content/homepage/sections/${section.id}`, {
            is_active: !section.is_active,
        });
    };

    const move = (direction: 'up' | 'down') => {
        router.post(
            `/admin/content/homepage/sections/${section.id}/move`,
            { direction },
            { preserveScroll: true },
        );
    };

    const remove = async () => {
        const confirmed = await confirmAction({
            title: 'Delete this homepage section?',
            description: `Delete the ${section.type_label} section${section.title ? ` “${section.title}”` : ''} and its items? This cannot be undone.`,
            confirmLabel: 'Delete section',
        });

        if (!confirmed) {
            return;
        }

        router.delete(`/admin/content/homepage/sections/${section.id}`);
    };

    return (
        <Card>
            <CardHeader>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="navy">
                                {index + 1}. {section.type_label}
                            </Badge>
                            <Badge
                                variant={section.is_active ? 'success' : 'soft'}
                            >
                                {section.is_active ? 'Active' : 'Hidden'}
                            </Badge>
                            {(section.starts_at || section.ends_at) && (
                                <Badge variant="warning">Scheduled</Badge>
                            )}
                        </div>
                        <CardTitle className="mt-2">
                            {section.title || 'Untitled section'}
                        </CardTitle>
                        <CardDescription>
                            {section.starts_at_label || section.ends_at_label
                                ? `${section.starts_at_label ? `From ${section.starts_at_label}` : ''}${section.starts_at_label && section.ends_at_label ? ' · ' : ''}${section.ends_at_label ? `Until ${section.ends_at_label}` : ''}`
                                : 'Always on when active.'}
                            {showsItems
                                ? ` · ${section.items.length} ${section.items.length === 1 ? 'item' : 'items'}`
                                : ''}
                        </CardDescription>
                    </div>
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Button
                            type="button"
                            size="icon-sm"
                            variant="outline"
                            aria-label={`Move ${section.type_label} section up`}
                            disabled={index === 0}
                            onClick={() => move('up')}
                        >
                            <ArrowUp aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            size="icon-sm"
                            variant="outline"
                            aria-label={`Move ${section.type_label} section down`}
                            disabled={index === total - 1}
                            onClick={() => move('down')}
                        >
                            <ArrowDown aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={toggleActive}
                        >
                            {section.is_active ? (
                                <EyeOff aria-hidden="true" />
                            ) : (
                                <Eye aria-hidden="true" />
                            )}
                            {section.is_active ? 'Hide' : 'Show'}
                        </Button>
                        <Button
                            type="button"
                            size="icon-sm"
                            variant="outline"
                            aria-label={`Delete ${section.type_label} section`}
                            onClick={remove}
                        >
                            <Trash2 aria-hidden="true" />
                        </Button>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="grid grid-cols-1 gap-4">
                <form onSubmit={submit} className="grid grid-cols-1 gap-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field
                            label="Section type"
                            htmlFor={`section-${section.id}-type`}
                            error={errors.type}
                        >
                            <select
                                id={`section-${section.id}-type`}
                                className={selectClass}
                                value={form.data.type}
                                onChange={(event) =>
                                    form.setData('type', event.target.value)
                                }
                            >
                                <option value="hero">Hero</option>
                                <option value="featured_categories">
                                    Featured categories
                                </option>
                                <option value="featured_products">
                                    Featured products
                                </option>
                                <option value="promotion">Promotion</option>
                                <option value="rich_text">Rich text</option>
                                <option value="trust_strip">Trust strip</option>
                            </select>
                        </Field>
                        <Field
                            label="Title"
                            htmlFor={`section-${section.id}-title`}
                            optional
                            error={errors.title}
                        >
                            <Input
                                id={`section-${section.id}-title`}
                                value={form.data.title}
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Subtitle / eyebrow"
                            htmlFor={`section-${section.id}-subtitle`}
                            optional
                            error={errors.subtitle}
                            className="sm:col-span-2"
                        >
                            <Input
                                id={`section-${section.id}-subtitle`}
                                value={form.data.subtitle}
                                onChange={(event) =>
                                    form.setData('subtitle', event.target.value)
                                }
                            />
                        </Field>
                    </div>

                    <Field
                        label="Body (Markdown)"
                        htmlFor={`section-${section.id}-body`}
                        optional
                        error={errors.body}
                        hint="Sanitized when rendered; raw HTML is stripped."
                    >
                        <Textarea
                            id={`section-${section.id}-body`}
                            rows={4}
                            value={form.data.body}
                            onChange={(event) =>
                                form.setData('body', event.target.value)
                            }
                        />
                    </Field>

                    {(showImage || showCta) && (
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            {showImage && (
                                <>
                                    <Field
                                        label="Image"
                                        htmlFor={`section-${section.id}-image`}
                                        optional
                                        error={errors.image}
                                        hint="JPG, PNG or WebP up to 5 MB."
                                    >
                                        <input
                                            id={`section-${section.id}-image`}
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            className="block w-full text-sm text-muted file:mr-3 file:rounded-full file:border-0 file:bg-electric-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-electric-700 hover:file:bg-electric-100"
                                            onChange={(event) =>
                                                form.setData(
                                                    'image',
                                                    event.target.files?.[0] ??
                                                        null,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Image description (alt text)"
                                        htmlFor={`section-${section.id}-image-alt`}
                                        required={Boolean(
                                            previewImage ||
                                            form.data.image ||
                                            hasExistingImage,
                                        )}
                                        error={errors.image_alt}
                                        hint="Required whenever an image is set. Describe what the image shows."
                                    >
                                        <Input
                                            id={`section-${section.id}-image-alt`}
                                            value={form.data.image_alt}
                                            onChange={(event) =>
                                                form.setData(
                                                    'image_alt',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    {previewImage && (
                                        <div className="flex items-center gap-3 sm:col-span-2">
                                            <img
                                                src={previewImage}
                                                alt={
                                                    form.data.image_alt ||
                                                    'Section image preview'
                                                }
                                                className="h-20 w-32 rounded-lg border border-line object-cover"
                                            />
                                            <label className="flex items-center gap-2 text-[13px] font-medium text-ink">
                                                <input
                                                    type="checkbox"
                                                    className="size-4 accent-electric-500"
                                                    checked={
                                                        form.data.remove_image
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'remove_image',
                                                            event.target
                                                                .checked,
                                                        )
                                                    }
                                                />
                                                Remove image on save
                                            </label>
                                        </div>
                                    )}
                                </>
                            )}
                            {showCta && (
                                <>
                                    <Field
                                        label="Button label"
                                        htmlFor={`section-${section.id}-cta-label`}
                                        optional
                                        error={errors.cta_label}
                                    >
                                        <Input
                                            id={`section-${section.id}-cta-label`}
                                            value={form.data.cta_label}
                                            onChange={(event) =>
                                                form.setData(
                                                    'cta_label',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Button link"
                                        htmlFor={`section-${section.id}-cta-href`}
                                        optional
                                        error={errors.cta_href}
                                        hint="e.g. /shop, /pages/about or /#about"
                                    >
                                        <Input
                                            id={`section-${section.id}-cta-href`}
                                            value={form.data.cta_href}
                                            onChange={(event) =>
                                                form.setData(
                                                    'cta_href',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </>
                            )}
                        </div>
                    )}

                    {form.data.type === 'hero' && (
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <Field
                                label="Secondary label"
                                htmlFor={`section-${section.id}-secondary-label`}
                                optional
                                error={errors.secondary_label}
                            >
                                <Input
                                    id={`section-${section.id}-secondary-label`}
                                    value={form.data.secondary_label}
                                    onChange={(event) =>
                                        form.setData(
                                            'secondary_label',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Secondary link"
                                htmlFor={`section-${section.id}-secondary-href`}
                                optional
                                error={errors.secondary_href}
                            >
                                <Input
                                    id={`section-${section.id}-secondary-href`}
                                    value={form.data.secondary_href}
                                    onChange={(event) =>
                                        form.setData(
                                            'secondary_href',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Small note"
                                htmlFor={`section-${section.id}-note`}
                                optional
                                error={errors.note}
                            >
                                <Input
                                    id={`section-${section.id}-note`}
                                    value={form.data.note}
                                    onChange={(event) =>
                                        form.setData('note', event.target.value)
                                    }
                                />
                            </Field>
                        </div>
                    )}

                    {form.data.type === 'promotion' && (
                        <Field
                            label="Highlight line"
                            htmlFor={`section-${section.id}-highlight`}
                            optional
                            error={errors.highlight}
                            hint="Shown in the small callout below the body."
                        >
                            <Input
                                id={`section-${section.id}-highlight`}
                                value={form.data.highlight}
                                onChange={(event) =>
                                    form.setData(
                                        'highlight',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    )}

                    {form.data.type === 'featured_products' && (
                        <Field
                            label="Maximum products"
                            htmlFor={`section-${section.id}-limit`}
                            optional
                            error={errors.limit}
                            hint="1 to 12. Leave blank to default to 4."
                        >
                            <Input
                                id={`section-${section.id}-limit`}
                                type="number"
                                min={1}
                                max={12}
                                value={form.data.limit}
                                onChange={(event) =>
                                    form.setData('limit', event.target.value)
                                }
                            />
                        </Field>
                    )}

                    <div className="grid grid-cols-1 gap-4 rounded-xl border border-line bg-surface-subtle/40 p-4 sm:grid-cols-2 lg:grid-cols-4">
                        <label className="flex items-center gap-2.5 text-sm font-medium text-ink">
                            <input
                                type="checkbox"
                                className="size-4 accent-electric-500"
                                checked={form.data.is_active}
                                onChange={(event) =>
                                    form.setData(
                                        'is_active',
                                        event.target.checked,
                                    )
                                }
                            />
                            Active on homepage
                        </label>
                        <Field
                            label="Starts at"
                            htmlFor={`section-${section.id}-starts`}
                            optional
                            error={errors.starts_at}
                        >
                            <Input
                                id={`section-${section.id}-starts`}
                                type="datetime-local"
                                value={form.data.starts_at}
                                onChange={(event) =>
                                    form.setData(
                                        'starts_at',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Ends at"
                            htmlFor={`section-${section.id}-ends`}
                            optional
                            error={errors.ends_at}
                        >
                            <Input
                                id={`section-${section.id}-ends`}
                                type="datetime-local"
                                value={form.data.ends_at}
                                onChange={(event) =>
                                    form.setData('ends_at', event.target.value)
                                }
                            />
                        </Field>
                        <div className="flex items-end">
                            <Button
                                type="submit"
                                disabled={form.processing}
                                className="w-full"
                            >
                                {form.processing ? (
                                    <Spinner />
                                ) : (
                                    <Save aria-hidden="true" />
                                )}
                                Save section
                            </Button>
                        </div>
                    </div>
                </form>

                {showsItems && (
                    <div className="grid grid-cols-1 gap-3 border-t border-line pt-5">
                        <div>
                            <h3 className="text-sm font-semibold text-ink">
                                Items
                            </h3>
                            <p className="text-[13px] text-muted">
                                {section.type === 'trust_strip'
                                    ? 'Short highlights shown in the ticker strip.'
                                    : section.type === 'featured_categories'
                                      ? 'Category or custom cards shown in the grid.'
                                      : 'Products or custom cards shown in the product strip.'}
                            </p>
                        </div>
                        {section.items.map((item, itemIndex) => (
                            <ItemRow
                                key={item.id}
                                item={item}
                                index={itemIndex}
                                total={section.items.length}
                                showProducts={
                                    section.type === 'featured_products'
                                }
                                showCategories={
                                    section.type === 'featured_categories'
                                }
                                productOptions={productOptions}
                                categoryOptions={categoryOptions}
                            />
                        ))}
                        <AddItemForm
                            sectionId={section.id}
                            showProducts={section.type === 'featured_products'}
                            showCategories={
                                section.type === 'featured_categories'
                            }
                            productOptions={productOptions}
                            categoryOptions={categoryOptions}
                        />
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function ItemRow({
    item,
    index,
    total,
    showProducts,
    showCategories,
    productOptions,
    categoryOptions,
}: {
    item: HomepageItemPayload;
    index: number;
    total: number;
    showProducts: boolean;
    showCategories: boolean;
    productOptions: Option[];
    categoryOptions: Option[];
}) {
    const form = useForm({
        product_id: item.product_id !== null ? String(item.product_id) : '',
        category_id: item.category_id !== null ? String(item.category_id) : '',
        title: item.title ?? '',
        subtitle: item.subtitle ?? '',
        body: item.body ?? '',
        href: item.href ?? '',
        image_alt: item.image_alt ?? '',
        image: null as File | null,
        remove_image: false,
        is_active: item.is_active,
    });

    const errors = form.errors as Record<string, string | undefined>;
    const hasExistingImage = item.image_url !== null && !form.data.remove_image;
    const previewImage =
        form.data.image !== null
            ? URL.createObjectURL(form.data.image)
            : hasExistingImage
              ? item.image_url
              : null;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, _method: 'put' }));
        form.post(`/admin/content/homepage/items/${item.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('image', 'remove_image'),
        });
    };

    const move = (direction: 'up' | 'down') => {
        router.post(
            `/admin/content/homepage/items/${item.id}/move`,
            { direction },
            { preserveScroll: true },
        );
    };

    const remove = async () => {
        const confirmed = await confirmAction({
            title: 'Remove this item from the section?',
            description: `Remove “${item.title || item.product_name || item.category_name || 'this item'}” from the section?`,
            confirmLabel: 'Remove item',
        });

        if (!confirmed) {
            return;
        }

        router.delete(`/admin/content/homepage/items/${item.id}`);
    };

    return (
        <div className="grid grid-cols-1 gap-3 rounded-xl border border-line bg-surface-subtle/40 p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="outline">Item {index + 1}</Badge>
                    {!item.is_active && <Badge variant="soft">Hidden</Badge>}
                    {(item.product_name || item.category_name) && (
                        <span className="text-[12.5px] text-muted">
                            Linked to {item.product_name ?? item.category_name}
                        </span>
                    )}
                </div>
                <div className="flex items-center gap-1.5">
                    <Button
                        type="button"
                        size="icon-sm"
                        variant="outline"
                        aria-label={`Move item ${index + 1} up`}
                        disabled={index === 0}
                        onClick={() => move('up')}
                    >
                        <ArrowUp aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        size="icon-sm"
                        variant="outline"
                        aria-label={`Move item ${index + 1} down`}
                        disabled={index === total - 1}
                        onClick={() => move('down')}
                    >
                        <ArrowDown aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        size="icon-sm"
                        variant="outline"
                        aria-label={`Remove item ${index + 1}`}
                        onClick={remove}
                    >
                        <Trash2 aria-hidden="true" />
                    </Button>
                </div>
            </div>

            <form onSubmit={submit} className="grid grid-cols-1 gap-3">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    {showProducts && (
                        <Field
                            label="Product"
                            htmlFor={`item-${item.id}-product`}
                            optional
                            error={errors.product_id}
                        >
                            <select
                                id={`item-${item.id}-product`}
                                className={selectClass}
                                value={form.data.product_id}
                                onChange={(event) =>
                                    form.setData(
                                        'product_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">No linked product</option>
                                {productOptions.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    {showCategories && (
                        <Field
                            label="Category"
                            htmlFor={`item-${item.id}-category`}
                            optional
                            error={errors.category_id}
                        >
                            <select
                                id={`item-${item.id}-category`}
                                className={selectClass}
                                value={form.data.category_id}
                                onChange={(event) =>
                                    form.setData(
                                        'category_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">No linked category</option>
                                {categoryOptions.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field
                        label="Title"
                        htmlFor={`item-${item.id}-title`}
                        optional
                        error={errors.title}
                        hint="Required unless a product or category is linked."
                    >
                        <Input
                            id={`item-${item.id}-title`}
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Subtitle"
                        htmlFor={`item-${item.id}-subtitle`}
                        optional
                        error={errors.subtitle}
                    >
                        <Input
                            id={`item-${item.id}-subtitle`}
                            value={form.data.subtitle}
                            onChange={(event) =>
                                form.setData('subtitle', event.target.value)
                            }
                        />
                    </Field>
                </div>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <Field
                        label="Link"
                        htmlFor={`item-${item.id}-href`}
                        optional
                        error={errors.href}
                        hint="Overrides the linked product or category link."
                    >
                        <Input
                            id={`item-${item.id}-href`}
                            value={form.data.href}
                            placeholder="/shop"
                            onChange={(event) =>
                                form.setData('href', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Image"
                        htmlFor={`item-${item.id}-image`}
                        optional
                        error={errors.image}
                    >
                        <input
                            id={`item-${item.id}-image`}
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            className="block w-full text-sm text-muted file:mr-3 file:rounded-full file:border-0 file:bg-electric-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-electric-700 hover:file:bg-electric-100"
                            onChange={(event) =>
                                form.setData(
                                    'image',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Image description (alt text)"
                        htmlFor={`item-${item.id}-image-alt`}
                        error={errors.image_alt}
                        hint="Required whenever an image is set."
                        className="sm:col-span-2"
                    >
                        <Input
                            id={`item-${item.id}-image-alt`}
                            value={form.data.image_alt}
                            onChange={(event) =>
                                form.setData('image_alt', event.target.value)
                            }
                        />
                    </Field>
                </div>

                {previewImage && (
                    <div className="flex items-center gap-3">
                        <img
                            src={previewImage}
                            alt={form.data.image_alt || 'Item image preview'}
                            className="h-16 w-24 rounded-lg border border-line object-cover"
                        />
                        <label className="flex items-center gap-2 text-[13px] font-medium text-ink">
                            <input
                                type="checkbox"
                                className="size-4 accent-electric-500"
                                checked={form.data.remove_image}
                                onChange={(event) =>
                                    form.setData(
                                        'remove_image',
                                        event.target.checked,
                                    )
                                }
                            />
                            Remove image on save
                        </label>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <label className="flex items-center gap-2.5 text-sm font-medium text-ink">
                        <input
                            type="checkbox"
                            className="size-4 accent-electric-500"
                            checked={form.data.is_active}
                            onChange={(event) =>
                                form.setData('is_active', event.target.checked)
                            }
                        />
                        Active
                    </label>
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {form.processing ? (
                            <Spinner />
                        ) : (
                            <Save aria-hidden="true" />
                        )}
                        Save item
                    </Button>
                </div>
            </form>
        </div>
    );
}

function AddItemForm({
    sectionId,
    showProducts,
    showCategories,
    productOptions,
    categoryOptions,
}: {
    sectionId: number;
    showProducts: boolean;
    showCategories: boolean;
    productOptions: Option[];
    categoryOptions: Option[];
}) {
    const form = useForm({
        product_id: '',
        category_id: '',
        title: '',
        subtitle: '',
        body: '',
        href: '',
        image_alt: '',
        image: null as File | null,
        is_active: true,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(`/admin/content/homepage/sections/${sectionId}/items`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
            },
        });
    };

    return (
        <details className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/40 p-4">
            <summary className="cursor-pointer text-sm font-semibold text-ink">
                Add item to this section
            </summary>
            <form onSubmit={submit} className="mt-4 grid grid-cols-1 gap-3">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    {showProducts && (
                        <Field
                            label="Product"
                            htmlFor={`new-item-${sectionId}-product`}
                            optional
                            error={form.errors.product_id}
                        >
                            <select
                                id={`new-item-${sectionId}-product`}
                                className={selectClass}
                                value={form.data.product_id}
                                onChange={(event) =>
                                    form.setData(
                                        'product_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">No linked product</option>
                                {productOptions.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    {showCategories && (
                        <Field
                            label="Category"
                            htmlFor={`new-item-${sectionId}-category`}
                            optional
                            error={form.errors.category_id}
                        >
                            <select
                                id={`new-item-${sectionId}-category`}
                                className={selectClass}
                                value={form.data.category_id}
                                onChange={(event) =>
                                    form.setData(
                                        'category_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">No linked category</option>
                                {categoryOptions.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field
                        label="Title"
                        htmlFor={`new-item-${sectionId}-title`}
                        optional
                        error={form.errors.title}
                        hint="Required unless a product or category is linked."
                    >
                        <Input
                            id={`new-item-${sectionId}-title`}
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Subtitle"
                        htmlFor={`new-item-${sectionId}-subtitle`}
                        optional
                        error={form.errors.subtitle}
                    >
                        <Input
                            id={`new-item-${sectionId}-subtitle`}
                            value={form.data.subtitle}
                            onChange={(event) =>
                                form.setData('subtitle', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Link"
                        htmlFor={`new-item-${sectionId}-href`}
                        optional
                        error={form.errors.href}
                    >
                        <Input
                            id={`new-item-${sectionId}-href`}
                            value={form.data.href}
                            placeholder="/shop"
                            onChange={(event) =>
                                form.setData('href', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Image"
                        htmlFor={`new-item-${sectionId}-image`}
                        optional
                        error={form.errors.image}
                    >
                        <input
                            id={`new-item-${sectionId}-image`}
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            className="block w-full text-sm text-muted file:mr-3 file:rounded-full file:border-0 file:bg-electric-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-electric-700 hover:file:bg-electric-100"
                            onChange={(event) =>
                                form.setData(
                                    'image',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Image description (alt text)"
                        htmlFor={`new-item-${sectionId}-image-alt`}
                        optional
                        error={form.errors.image_alt}
                        hint="Required when uploading an image."
                    >
                        <Input
                            id={`new-item-${sectionId}-image-alt`}
                            value={form.data.image_alt}
                            onChange={(event) =>
                                form.setData('image_alt', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <label className="flex items-center gap-2.5 text-sm font-medium text-ink">
                    <input
                        type="checkbox"
                        className="size-4 accent-electric-500"
                        checked={form.data.is_active}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />
                    Active
                </label>
                <div>
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {form.processing ? (
                            <Spinner />
                        ) : (
                            <Plus aria-hidden="true" />
                        )}
                        Add item
                    </Button>
                </div>
            </form>
        </details>
    );
}

export default function HomepageIndex({
    sections,
    types,
    productOptions,
    categoryOptions,
}: HomepageIndexProps) {
    return (
        <AdminLayout
            title="Homepage"
            description="Order and edit the hero, featured categories, featured products, promotions, rich text and trust strip sections shown on the homepage."
            active="content"
        >
            <div className="grid max-w-5xl gap-5">
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <Button asChild size="sm" variant="outline">
                        <Link href="/admin/content/links">Link checker</Link>
                    </Button>
                    <Button asChild size="sm" variant="secondary">
                        <a
                            href="/admin/content/homepage/preview"
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Eye aria-hidden="true" />
                            Preview current homepage
                        </a>
                    </Button>
                </div>

                <NewSectionForm types={types} />

                {sections.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                            <span className="flex size-12 items-center justify-center rounded-2xl bg-electric-50 text-electric-600">
                                <ImageIcon
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </span>
                            <h2 className="font-display text-lg font-semibold text-ink">
                                No homepage sections
                            </h2>
                            <p className="max-w-md text-sm text-muted">
                                Add a section above to start building the
                                homepage. A simple shop link is shown until
                                then.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    sections.map((section, index) => (
                        <SectionCard
                            key={section.id}
                            section={section}
                            index={index}
                            total={sections.length}
                            productOptions={productOptions}
                            categoryOptions={categoryOptions}
                        />
                    ))
                )}
            </div>
        </AdminLayout>
    );
}
