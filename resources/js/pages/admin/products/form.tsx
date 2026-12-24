import { confirmAction } from '@/components/admin/confirm-dialog';
import { ProductImage } from '@/components/storefront/product-image';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';
import type { ProductImagePayload } from '@/types/catalogue';
import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ImagePlus,
    Plus,
    Star,
    Trash2,
    Wand2,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

interface CategoryChild {
    id: number;
    name: string;
    slug: string;
    is_active: boolean;
}

interface CategoryOption extends CategoryChild {
    children: CategoryChild[];
}

interface AttributeOption {
    id: number;
    name: string;
    slug: string;
    type: 'text' | 'number' | 'boolean';
    unit: string | null;
    is_filterable: boolean;
}

interface StockMovementRow {
    id: number;
    sku: string | null;
    quantity: number;
    stock_after: number;
    reason: string;
    note: string | null;
    user: string | null;
    created_at: string | null;
}

interface ProductVariantPayload {
    id: number;
    name: string | null;
    sku: string;
    price: number;
    compare_at_price: number | null;
    stock: number;
    low_stock_threshold: number;
    is_active: boolean;
    options: Record<string, string>;
}

interface ProductPayload {
    id: number;
    name: string;
    slug: string;
    short_description: string | null;
    description: string | null;
    status: string;
    is_featured: boolean;
    meta_title: string | null;
    meta_description: string | null;
    category_id: number;
    url: string;
    attributes: Record<string, string>;
    option_groups: Array<{ name: string; values: string[] }>;
    variants: ProductVariantPayload[];
    images: ProductImagePayload[];
}

interface ProductFormProps {
    product: ProductPayload | null;
    category_tree: CategoryOption[];
    attributes: AttributeOption[];
    stock_movements: StockMovementRow[];
}

interface OptionGroupDraft {
    key: string;
    name: string;
    valuesText: string;
}

interface VariantRow {
    clientKey: string;
    id: number | null;
    name: string;
    sku: string;
    price: string;
    compare_at_price: string;
    stock: string;
    low_stock_threshold: string;
    is_active: boolean;
    options: Record<number, string>;
}

interface ServerVariantState {
    stock: string;
    low_stock_threshold: string;
    is_active: boolean;
}

const snapshotVariants = (
    items: ProductVariantPayload[],
): Map<number, ServerVariantState> =>
    new Map<number, ServerVariantState>(
        items.map((variant): [number, ServerVariantState] => [
            variant.id,
            {
                stock: String(variant.stock),
                low_stock_threshold: String(variant.low_stock_threshold ?? 5),
                is_active: variant.is_active,
            },
        ]),
    );

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

let keySequence = 0;
const nextKey = (): string => {
    keySequence += 1;

    return `row-${keySequence}`;
};

const parseValues = (text: string): string[] => {
    const seen = new Set<string>();
    const values: string[] = [];

    for (const part of text.split(/[\n,]+/)) {
        const value = part.trim();
        const normalized = value.toLowerCase();

        if (value === '' || seen.has(normalized)) {
            continue;
        }

        seen.add(normalized);
        values.push(value);
    }

    return values;
};

function OptionValuesInput({
    id,
    valuesText,
    placeholder,
    onChange,
}: {
    id: string;
    valuesText: string;
    placeholder?: string;
    onChange: (valuesText: string) => void;
}) {
    const values = parseValues(valuesText);
    const [draft, setDraft] = useState('');

    const commit = (raw: string) => {
        const parts = parseValues(raw);

        if (parts.length === 0) {
            setDraft('');

            return;
        }

        onChange(parseValues([...values, ...parts].join(', ')).join(', '));
        setDraft('');
    };

    const removeValue = (target: string) => {
        onChange(
            values
                .filter((value) => value.toLowerCase() !== target.toLowerCase())
                .join(', '),
        );
    };

    return (
        <div className="flex min-h-11 w-full flex-wrap items-center gap-1.5 rounded-xl border border-line bg-surface px-2.5 py-2 shadow-[inset_0_1px_2px_rgba(11,30,53,0.03)] transition-[border-color,box-shadow] duration-200 focus-within:border-electric-500 focus-within:ring-4 focus-within:ring-electric-500/12">
            {values.map((value) => (
                <span
                    key={value}
                    className="inline-flex max-w-full items-center gap-1 rounded-full bg-electric-50 py-1 pr-1 pl-2.5 text-xs font-semibold text-electric-700 ring-1 ring-electric-100"
                >
                    <span className="max-w-[180px] truncate">{value}</span>
                    <button
                        type="button"
                        onClick={() => removeValue(value)}
                        aria-label={`Remove ${value}`}
                        className="inline-flex size-4 shrink-0 items-center justify-center rounded-full text-electric-600 transition-colors hover:bg-electric-100 hover:text-electric-800"
                    >
                        <X aria-hidden="true" className="size-3" />
                    </button>
                </span>
            ))}
            <input
                id={id}
                value={draft}
                placeholder={
                    values.length === 0 ? placeholder : 'Add another value…'
                }
                className="h-7 min-w-[8.5rem] flex-1 bg-transparent px-1 text-sm text-ink placeholder:text-muted/65 focus:outline-none"
                onChange={(event) => {
                    const next = event.target.value;

                    if (/[\n,]/.test(next)) {
                        commit(next);
                    } else {
                        setDraft(next);
                    }
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        commit(draft);
                    } else if (
                        event.key === 'Backspace' &&
                        draft === '' &&
                        values.length > 0
                    ) {
                        removeValue(values[values.length - 1]);
                    }
                }}
                onBlur={() => {
                    if (draft.trim() !== '') {
                        commit(draft);
                    }
                }}
            />
        </div>
    );
}

const sanitizeSkuPart = (value: string): string =>
    value
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '')
        .slice(0, 12);

const formatPrice = (value: number | null): string =>
    value === null ? '' : String(value);

const groupsFromProduct = (
    product: ProductPayload | null,
): OptionGroupDraft[] =>
    (product?.option_groups ?? []).map((group) => ({
        key: nextKey(),
        name: group.name,
        valuesText: group.values.join(', '),
    }));

const variantsFromProduct = (
    product: ProductPayload | null,
    groupCount: number,
): VariantRow[] => {
    if (product === null) {
        return [
            {
                clientKey: nextKey(),
                id: null,
                name: '',
                sku: '',
                price: '',
                compare_at_price: '',
                stock: '0',
                low_stock_threshold: '5',
                is_active: true,
                options: {},
            },
        ];
    }

    return product.variants.map((variant) => {
        const options: Record<number, string> = {};

        for (let index = 0; index < groupCount; index++) {
            options[index] =
                variant.options[index] ?? variant.options[String(index)] ?? '';
        }

        return {
            clientKey: nextKey(),
            id: variant.id,
            name: variant.name ?? '',
            sku: variant.sku,
            price: formatPrice(variant.price),
            compare_at_price: formatPrice(variant.compare_at_price),
            stock: String(variant.stock),
            low_stock_threshold: String(variant.low_stock_threshold ?? 5),
            is_active: variant.is_active,
            options,
        };
    });
};

const buildCombinations = (valueLists: string[][]): string[][] => {
    if (valueLists.length === 0) {
        return [[]];
    }

    return valueLists.reduce<string[][]>(
        (combinations, values) =>
            combinations.flatMap((combination) =>
                values.map((value) => [...combination, value]),
            ),
        [[]],
    );
};

const combinationSignature = (values: string[]): string =>
    values.map((value) => value.trim().toLowerCase()).join('|');

interface ReconcileResult {
    variants: VariantRow[];
    error: string | null;
}

const reconcileVariants = (
    groups: OptionGroupDraft[],
    rows: VariantRow[],
    skuPrefix: string,
): ReconcileResult => {
    const parsed: Array<{ name: string; values: string[] }> = [];

    for (const group of groups) {
        const name = group.name.trim();
        const values = parseValues(group.valuesText);

        if (name === '' || values.length === 0) {
            return {
                variants: rows,
                error: 'Every option group needs a name and at least one value before variants can be generated.',
            };
        }

        parsed.push({ name, values });
    }

    const total = parsed.reduce(
        (count, group) => count * group.values.length,
        1,
    );

    if (total > 200) {
        return {
            variants: rows,
            error: 'Up to 200 variants can be generated at once. Reduce the number of option values.',
        };
    }

    const existingBySignature = new Map<string, VariantRow>();

    for (const row of rows) {
        const signature = combinationSignature(
            parsed.map((_, index) => row.options[index] ?? ''),
        );

        if (!existingBySignature.has(signature)) {
            existingBySignature.set(signature, row);
        }
    }

    const fallbackPrice =
        rows.find((row) => row.price.trim() !== '')?.price ?? '';
    const existingSkus = new Set(
        rows.map((row) => row.sku.trim().toLowerCase()),
    );
    const usedSkus = new Set<string>();
    const combinations = buildCombinations(parsed.map((group) => group.values));
    const nextRows: VariantRow[] = [];

    combinations.forEach((combination) => {
        const signature = combinationSignature(combination);
        const options: Record<number, string> = {};
        combination.forEach((value, index) => {
            options[index] = value;
        });

        const matched = existingBySignature.get(signature);

        if (matched !== undefined) {
            existingBySignature.delete(signature);
            usedSkus.add(matched.sku.trim().toLowerCase());
            nextRows.push({ ...matched, options });

            return;
        }

        const label = combination.join(' / ');
        const baseSku =
            [
                skuPrefix,
                ...combination
                    .map(sanitizeSkuPart)
                    .filter((part) => part !== ''),
            ]
                .filter((part) => part !== '')
                .join('-')
                .slice(0, 72) || 'VC-SKU';

        let sku = baseSku;
        let suffix = 2;

        while (
            usedSkus.has(sku.toLowerCase()) ||
            (existingSkus.has(sku.toLowerCase()) &&
                !nextRows.some(
                    (row) => row.sku.toLowerCase() === sku.toLowerCase(),
                ))
        ) {
            sku = `${baseSku.slice(0, 70)}-${suffix}`;
            suffix += 1;
        }

        usedSkus.add(sku.toLowerCase());

        nextRows.push({
            clientKey: nextKey(),
            id: null,
            name: label,
            sku,
            price: fallbackPrice,
            compare_at_price: '',
            stock: '0',
            low_stock_threshold: '5',
            is_active: true,
            options,
        });
    });

    return { variants: nextRows, error: null };
};

const slugify = (value: string): string =>
    value
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

export default function ProductForm({
    product,
    category_tree,
    attributes,
    stock_movements,
}: ProductFormProps) {
    const [groups, setGroups] = useState<OptionGroupDraft[]>(() =>
        groupsFromProduct(product),
    );
    const [variants, setVariants] = useState<VariantRow[]>(() =>
        variantsFromProduct(product, product?.option_groups.length ?? 0),
    );
    const [isStale, setIsStale] = useState(false);
    const [generatorError, setGeneratorError] = useState<string | null>(null);

    const form = useForm({
        name: product?.name ?? '',
        slug: product?.slug ?? '',
        category_id: product ? String(product.category_id) : '',
        short_description: product?.short_description ?? '',
        description: product?.description ?? '',
        status: product?.status ?? 'draft',
        is_featured: product?.is_featured ?? false,
        meta_title: product?.meta_title ?? '',
        meta_description: product?.meta_description ?? '',
        stock_note: '',
        attributes: Object.fromEntries(
            attributes.map((attribute) => [
                attribute.slug,
                product?.attributes[attribute.slug] ?? '',
            ]),
        ) as Record<string, string>,
    });

    const errors = form.errors as Record<string, string | undefined>;
    const errorSummary = Array.from(
        new Set(
            Object.values(errors).filter((message): message is string =>
                Boolean(message),
            ),
        ),
    );

    const variantsRef = useRef(variants);
    variantsRef.current = variants;
    const serverVariantsRef = useRef(snapshotVariants(product?.variants ?? []));

    // Stock adjustments saved below reload the product prop. Adopt those new
    // server values unless the field has an unsaved local edit, so a later
    // "Save product" never overwrites fresh stock with stale numbers.
    useEffect(() => {
        if (product === null) {
            return;
        }

        const previous = serverVariantsRef.current;
        const nextSnapshot = snapshotVariants(product.variants);
        let changed = false;

        const updated = variantsRef.current.map((variant) => {
            if (variant.id === null) {
                return variant;
            }

            const server = nextSnapshot.get(variant.id);

            if (!server) {
                return variant;
            }

            const before = previous.get(variant.id);
            const nextStock =
                before === undefined || variant.stock === before.stock
                    ? server.stock
                    : variant.stock;
            const nextThreshold =
                before === undefined ||
                variant.low_stock_threshold === before.low_stock_threshold
                    ? server.low_stock_threshold
                    : variant.low_stock_threshold;
            const nextActive =
                before === undefined || variant.is_active === before.is_active
                    ? server.is_active
                    : variant.is_active;

            if (
                nextStock === variant.stock &&
                nextThreshold === variant.low_stock_threshold &&
                nextActive === variant.is_active
            ) {
                return variant;
            }

            changed = true;

            return {
                ...variant,
                stock: nextStock,
                low_stock_threshold: nextThreshold,
                is_active: nextActive,
            };
        });

        serverVariantsRef.current = nextSnapshot;

        if (changed) {
            setVariants(updated);
        }
    }, [product]);

    const skuPrefix = (): string => {
        const source =
            slugify(form.data.slug) || slugify(form.data.name) || 'vc';

        return source
            .toUpperCase()
            .replace(/[^A-Z0-9]+/g, '-')
            .slice(0, 24);
    };

    const addGroup = () => {
        if (groups.length >= 3) {
            return;
        }

        setGroups((current) => [
            ...current,
            { key: nextKey(), name: '', valuesText: '' },
        ]);
        setIsStale(true);
        setGeneratorError(null);
    };

    const updateGroup = (
        key: string,
        patch: Partial<Pick<OptionGroupDraft, 'name' | 'valuesText'>>,
    ) => {
        setGroups((current) =>
            current.map((group) =>
                group.key === key ? { ...group, ...patch } : group,
            ),
        );
        setIsStale(true);
        setGeneratorError(null);
    };

    const removeGroup = (key: string) => {
        setGroups((current) => current.filter((group) => group.key !== key));
        setIsStale(true);
        setGeneratorError(
            'Options changed. Generate variants to refresh the combinations.',
        );
    };

    const generateVariants = () => {
        const result = reconcileVariants(groups, variants, skuPrefix());

        if (result.error !== null) {
            setGeneratorError(result.error);

            return;
        }

        setVariants(result.variants);
        setGeneratorError(null);
        setIsStale(false);
    };

    const updateVariant = (
        clientKey: string,
        patch: Partial<Omit<VariantRow, 'clientKey' | 'options'>>,
    ) => {
        setVariants((current) =>
            current.map((variant) =>
                variant.clientKey === clientKey
                    ? { ...variant, ...patch }
                    : variant,
            ),
        );
    };

    const removeVariant = (clientKey: string) => {
        setVariants((current) => {
            if (current.length <= 1) {
                return current;
            }

            return current.filter((variant) => variant.clientKey !== clientKey);
        });
    };

    const setAttribute = (slug: string, value: string) => {
        form.setData('attributes', {
            ...form.data.attributes,
            [slug]: value,
        });
    };

    const variantError = (index: number, field: string): string | undefined =>
        errors[`variants.${index}.${field}`] ?? errors[`variants.${index}`];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setGeneratorError(null);

        if (groups.length === 0 && variants.length > 1) {
            setGeneratorError(
                'Add an option group to create more than one variant, or remove the extra variants.',
            );

            return;
        }

        const reconciled = reconcileVariants(groups, variants, skuPrefix());

        if (reconciled.error !== null) {
            setGeneratorError(reconciled.error);

            return;
        }

        const finalVariants = reconciled.variants;

        setVariants(finalVariants);
        setIsStale(false);

        const payloadGroups = groups.map((group) => ({
            name: group.name.trim(),
            values: parseValues(group.valuesText),
        }));

        form.transform(() => ({
            name: form.data.name,
            slug: product !== null ? form.data.slug.trim() : '',
            category_id: form.data.category_id,
            short_description: form.data.short_description,
            description: form.data.description,
            status: form.data.status,
            is_featured: form.data.is_featured,
            meta_title: form.data.meta_title,
            meta_description: form.data.meta_description,
            stock_note:
                form.data.stock_note.trim() === ''
                    ? null
                    : form.data.stock_note.trim(),
            attributes: Object.fromEntries(
                Object.entries(form.data.attributes).filter(
                    ([, value]) => value.trim() !== '',
                ),
            ),
            option_groups: payloadGroups,
            variants: finalVariants.map((variant) => ({
                id: variant.id,
                name: variant.name.trim() === '' ? null : variant.name.trim(),
                sku: variant.sku.trim(),
                price: variant.price,
                compare_at_price:
                    variant.compare_at_price.trim() === ''
                        ? null
                        : variant.compare_at_price,
                stock: variant.stock === '' ? 0 : variant.stock,
                low_stock_threshold:
                    variant.low_stock_threshold.trim() === ''
                        ? null
                        : variant.low_stock_threshold,
                is_active: variant.is_active,
                options: variant.options,
            })),
        }));

        const options = {
            preserveState: false,
        };

        if (product !== null) {
            form.put(`/admin/products/${product.id}`, options);
        } else {
            form.post('/admin/products', options);
        }
    };

    const title = product !== null ? `Edit ${product.name}` : 'New product';
    const metaTitleLength = form.data.meta_title.length;
    const metaDescriptionLength = form.data.meta_description.length;

    return (
        <AdminLayout
            title={title}
            description={
                product !== null
                    ? 'Update details, variants, imagery and stock for this product.'
                    : 'Create a product, generate its variants, then add images.'
            }
            active="catalogue"
        >
            <div className="grid grid-cols-1 gap-6">
                <form onSubmit={submit} className="grid grid-cols-1 gap-5">
                    {errorSummary.length > 0 && (
                        <Alert
                            variant="danger"
                            title="Please fix the following before saving"
                        >
                            <ul className="mt-1 list-disc space-y-1 pl-5">
                                {errorSummary.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        </Alert>
                    )}

                    <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_330px] xl:items-start">
                        <div className="grid grid-cols-1 gap-5">
                            <Card>
                                <CardHeader>
                                    <CardTitle>Product details</CardTitle>
                                    <CardDescription>
                                        The name, copy and URL shown on the
                                        storefront.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-4">
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <Field
                                            label="Name"
                                            htmlFor="product-name"
                                            required
                                            error={errors.name}
                                        >
                                            <Input
                                                id="product-name"
                                                value={form.data.name}
                                                maxLength={180}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'name',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="e.g. Nebula Pod Kit"
                                            />
                                        </Field>
                                        <Field
                                            label="Slug"
                                            htmlFor="product-slug"
                                            error={errors.slug}
                                            hint={
                                                product !== null
                                                    ? 'The URL is locked after creation so shared links keep working. It was generated from the product name.'
                                                    : 'Generated automatically from the product name when you save.'
                                            }
                                        >
                                            <Input
                                                id="product-slug"
                                                value={
                                                    product !== null
                                                        ? form.data.slug
                                                        : slugify(
                                                              form.data.name,
                                                          )
                                                }
                                                readOnly
                                                aria-readonly="true"
                                                tabIndex={-1}
                                                placeholder="Generated from the name"
                                                className="cursor-default border-line bg-surface-subtle text-ink-soft focus-visible:border-line focus-visible:ring-0"
                                            />
                                        </Field>
                                    </div>

                                    <Field
                                        label="Short description"
                                        htmlFor="product-short-description"
                                        optional
                                        error={errors.short_description}
                                        hint="One or two lines used on catalogue cards and search results."
                                    >
                                        <Textarea
                                            id="product-short-description"
                                            rows={2}
                                            value={form.data.short_description}
                                            maxLength={500}
                                            onChange={(event) =>
                                                form.setData(
                                                    'short_description',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>

                                    <Field
                                        label="Description"
                                        htmlFor="product-description"
                                        optional
                                        error={errors.description}
                                        hint="Full product copy shown on the product page. Line breaks become paragraphs."
                                    >
                                        <Textarea
                                            id="product-description"
                                            rows={6}
                                            value={form.data.description}
                                            maxLength={20000}
                                            onChange={(event) =>
                                                form.setData(
                                                    'description',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="grid grid-cols-1 gap-1.5">
                                            <CardTitle>Attributes</CardTitle>
                                            <CardDescription>
                                                Filterable specs used by the
                                                storefront filters. Leave a
                                                field blank to omit it.
                                            </CardDescription>
                                        </div>
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link href="/admin/attributes">
                                                Manage attributes
                                            </Link>
                                        </Button>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {attributes.length === 0 ? (
                                        <p className="text-sm text-muted">
                                            No attributes exist yet. Create them
                                            in the attributes area to add specs
                                            to products.
                                        </p>
                                    ) : (
                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            {attributes.map((attribute) => {
                                                const value =
                                                    form.data.attributes[
                                                        attribute.slug
                                                    ] ?? '';

                                                return (
                                                    <Field
                                                        key={attribute.id}
                                                        label={attribute.name}
                                                        htmlFor={`attribute-${attribute.slug}`}
                                                        optional
                                                        error={
                                                            errors[
                                                                `attributes.${attribute.slug}`
                                                            ]
                                                        }
                                                    >
                                                        {attribute.type ===
                                                        'boolean' ? (
                                                            <select
                                                                id={`attribute-${attribute.slug}`}
                                                                className={
                                                                    selectClass
                                                                }
                                                                value={value}
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setAttribute(
                                                                        attribute.slug,
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                            >
                                                                <option value="">
                                                                    Not set
                                                                </option>
                                                                <option value="1">
                                                                    Yes
                                                                </option>
                                                                <option value="0">
                                                                    No
                                                                </option>
                                                            </select>
                                                        ) : attribute.type ===
                                                          'number' ? (
                                                            <div className="relative">
                                                                <Input
                                                                    id={`attribute-${attribute.slug}`}
                                                                    type="number"
                                                                    inputMode="decimal"
                                                                    step="any"
                                                                    value={
                                                                        value
                                                                    }
                                                                    className={cn(
                                                                        attribute.unit &&
                                                                            'pr-14',
                                                                    )}
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setAttribute(
                                                                            attribute.slug,
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                />
                                                                {attribute.unit && (
                                                                    <span className="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-xs font-medium text-muted">
                                                                        {
                                                                            attribute.unit
                                                                        }
                                                                    </span>
                                                                )}
                                                            </div>
                                                        ) : (
                                                            <Input
                                                                id={`attribute-${attribute.slug}`}
                                                                value={value}
                                                                maxLength={255}
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setAttribute(
                                                                        attribute.slug,
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </Field>
                                                );
                                            })}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>Variants and options</CardTitle>
                                    <CardDescription>
                                        Options describe the choices a shopper
                                        picks on the product page (for example
                                        Strength and Flavour). Each combination
                                        of choices becomes a variant with its
                                        own SKU, price and stock.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-5">
                                    <Alert
                                        variant="info"
                                        title="How variants work — example"
                                    >
                                        <p className="text-[13px] leading-relaxed">
                                            Add a group called{' '}
                                            <strong>Strength</strong> with
                                            values <code>10mg, 20mg</code>, then
                                            a second group called{' '}
                                            <strong>Flavour</strong> with{' '}
                                            <code>Mint, Mango</code>. Selecting{' '}
                                            <strong>Generate variants</strong>{' '}
                                            creates four variants: 10mg / Mint,
                                            10mg / Mango, 20mg / Mint and 20mg /
                                            Mango. Give each one its own SKU,
                                            price and stock. A product with no
                                            option groups just uses the single
                                            default variant below.
                                        </p>
                                    </Alert>
                                    {groups.length === 0 ? (
                                        <p className="rounded-2xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-4 text-sm text-muted">
                                            No option groups yet. The product
                                            uses a single default variant — set
                                            its SKU, price and stock in the row
                                            below. To sell sizes or strengths,
                                            add an option group.
                                        </p>
                                    ) : (
                                        <div className="grid grid-cols-1 gap-4">
                                            {groups.map((group, groupIndex) => (
                                                <div
                                                    key={group.key}
                                                    className="grid grid-cols-1 gap-3 rounded-2xl border border-line bg-surface-subtle/40 p-4"
                                                >
                                                    <div className="flex items-center justify-between gap-3">
                                                        <span className="font-mono text-[10.5px] font-semibold tracking-[0.12em] text-muted uppercase">
                                                            Option group{' '}
                                                            {groupIndex + 1}
                                                        </span>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                removeGroup(
                                                                    group.key,
                                                                )
                                                            }
                                                        >
                                                            <X aria-hidden="true" />
                                                            Remove
                                                        </Button>
                                                    </div>
                                                    <div className="grid grid-cols-1 items-start gap-3 sm:grid-cols-[220px_minmax(0,1fr)]">
                                                        <Field
                                                            label="Group name"
                                                            htmlFor={`group-name-${group.key}`}
                                                            required
                                                            error={
                                                                errors[
                                                                    `option_groups.${groupIndex}.name`
                                                                ]
                                                            }
                                                        >
                                                            <Input
                                                                id={`group-name-${group.key}`}
                                                                value={
                                                                    group.name
                                                                }
                                                                maxLength={80}
                                                                placeholder="e.g. Strength"
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateGroup(
                                                                        group.key,
                                                                        {
                                                                            name: event
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </Field>
                                                        <Field
                                                            label="Values"
                                                            htmlFor={`group-values-${group.key}`}
                                                            required
                                                            error={
                                                                errors[
                                                                    `option_groups.${groupIndex}.values`
                                                                ] ??
                                                                errors[
                                                                    `option_groups.${groupIndex}`
                                                                ]
                                                            }
                                                            hint="Type a value and press comma or Enter. Remove one with its × button."
                                                        >
                                                            <OptionValuesInput
                                                                id={`group-values-${group.key}`}
                                                                valuesText={
                                                                    group.valuesText
                                                                }
                                                                placeholder="Type a value, then comma or Enter"
                                                                onChange={(
                                                                    valuesText,
                                                                ) =>
                                                                    updateGroup(
                                                                        group.key,
                                                                        {
                                                                            valuesText,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </Field>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    <div className="flex flex-wrap items-center gap-2.5">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={groups.length >= 3}
                                            onClick={addGroup}
                                        >
                                            <Plus aria-hidden="true" />
                                            Add option group
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            disabled={
                                                groups.length === 0 ||
                                                variants.length === 0
                                            }
                                            onClick={generateVariants}
                                        >
                                            <Wand2 aria-hidden="true" />
                                            Generate variants
                                        </Button>
                                        {groups.length >= 3 && (
                                            <span className="text-xs text-muted">
                                                Maximum of three option groups.
                                            </span>
                                        )}
                                    </div>

                                    {generatorError !== null && (
                                        <Alert variant="warning">
                                            {generatorError}
                                        </Alert>
                                    )}

                                    {isStale && generatorError === null && (
                                        <Alert variant="info">
                                            Option groups changed. Select
                                            Generate variants to refresh the
                                            combinations before saving.
                                        </Alert>
                                    )}

                                    <p className="text-[13px] leading-relaxed text-muted">
                                        <span className="font-medium text-ink-soft">
                                            Display name
                                        </span>{' '}
                                        is optional — leave it blank and
                                        shoppers see the option values instead.{' '}
                                        <span className="font-medium text-ink-soft">
                                            Compare at
                                        </span>{' '}
                                        is the original price before a discount:
                                        it shows crossed out next to the price
                                        you charge. Leave it blank when the item
                                        isn’t on sale.
                                    </p>

                                    <div className="grid grid-cols-1 gap-3">
                                        {variants.map((variant, index) => (
                                            <div
                                                key={variant.clientKey}
                                                className="grid grid-cols-1 gap-3 rounded-2xl border border-line bg-surface p-4"
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        {groups.length === 0 ? (
                                                            <Badge variant="soft">
                                                                Default variant
                                                            </Badge>
                                                        ) : (
                                                            groups.map(
                                                                (
                                                                    group,
                                                                    groupIndex,
                                                                ) =>
                                                                    variant
                                                                        .options[
                                                                        groupIndex
                                                                    ] ? (
                                                                        <Badge
                                                                            key={
                                                                                group.key
                                                                            }
                                                                            variant="brand"
                                                                        >
                                                                            {group.name.trim() ||
                                                                                `Group ${groupIndex + 1}`}
                                                                            :{' '}
                                                                            {
                                                                                variant
                                                                                    .options[
                                                                                    groupIndex
                                                                                ]
                                                                            }
                                                                        </Badge>
                                                                    ) : null,
                                                            )
                                                        )}
                                                        {variant.id !==
                                                            null && (
                                                            <Badge variant="outline">
                                                                Saved
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    {variants.length > 1 && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon-sm"
                                                            aria-label={`Remove variant ${index + 1}`}
                                                            onClick={() =>
                                                                removeVariant(
                                                                    variant.clientKey,
                                                                )
                                                            }
                                                        >
                                                            <Trash2 aria-hidden="true" />
                                                        </Button>
                                                    )}
                                                </div>

                                                <div className="grid grid-cols-1 items-start gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                                    <Field
                                                        label="SKU"
                                                        htmlFor={`variant-sku-${variant.clientKey}`}
                                                        required
                                                        error={variantError(
                                                            index,
                                                            'sku',
                                                        )}
                                                    >
                                                        <Input
                                                            id={`variant-sku-${variant.clientKey}`}
                                                            value={variant.sku}
                                                            maxLength={80}
                                                            title={variant.sku}
                                                            placeholder="e.g. VC-NEB-10MG-MNT"
                                                            onChange={(event) =>
                                                                updateVariant(
                                                                    variant.clientKey,
                                                                    {
                                                                        sku: event
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Display name"
                                                        htmlFor={`variant-name-${variant.clientKey}`}
                                                        optional
                                                        error={variantError(
                                                            index,
                                                            'name',
                                                        )}
                                                    >
                                                        <Input
                                                            id={`variant-name-${variant.clientKey}`}
                                                            value={variant.name}
                                                            maxLength={120}
                                                            placeholder="e.g. 10mg · Mint"
                                                            onChange={(event) =>
                                                                updateVariant(
                                                                    variant.clientKey,
                                                                    {
                                                                        name: event
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Price (KES)"
                                                        htmlFor={`variant-price-${variant.clientKey}`}
                                                        required
                                                        error={variantError(
                                                            index,
                                                            'price',
                                                        )}
                                                    >
                                                        <Input
                                                            id={`variant-price-${variant.clientKey}`}
                                                            type="number"
                                                            inputMode="decimal"
                                                            min="0"
                                                            step="0.01"
                                                            value={
                                                                variant.price
                                                            }
                                                            onChange={(event) =>
                                                                updateVariant(
                                                                    variant.clientKey,
                                                                    {
                                                                        price: event
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Compare at"
                                                        htmlFor={`variant-compare-${variant.clientKey}`}
                                                        optional
                                                        error={variantError(
                                                            index,
                                                            'compare_at_price',
                                                        )}
                                                    >
                                                        <Input
                                                            id={`variant-compare-${variant.clientKey}`}
                                                            type="number"
                                                            inputMode="decimal"
                                                            min="0"
                                                            step="0.01"
                                                            placeholder="Original price"
                                                            value={
                                                                variant.compare_at_price
                                                            }
                                                            onChange={(event) =>
                                                                updateVariant(
                                                                    variant.clientKey,
                                                                    {
                                                                        compare_at_price:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Stock"
                                                        htmlFor={`variant-stock-${variant.clientKey}`}
                                                        required
                                                        error={variantError(
                                                            index,
                                                            'stock',
                                                        )}
                                                    >
                                                        <Input
                                                            id={`variant-stock-${variant.clientKey}`}
                                                            type="number"
                                                            inputMode="numeric"
                                                            min="0"
                                                            step="1"
                                                            value={
                                                                variant.stock
                                                            }
                                                            onChange={(event) =>
                                                                updateVariant(
                                                                    variant.clientKey,
                                                                    {
                                                                        stock: event
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Low stock alert at"
                                                        htmlFor={`variant-threshold-${variant.clientKey}`}
                                                        error={variantError(
                                                            index,
                                                            'low_stock_threshold',
                                                        )}
                                                    >
                                                        <Input
                                                            id={`variant-threshold-${variant.clientKey}`}
                                                            type="number"
                                                            inputMode="numeric"
                                                            min="0"
                                                            step="1"
                                                            placeholder="5"
                                                            value={
                                                                variant.low_stock_threshold
                                                            }
                                                            onChange={(event) =>
                                                                updateVariant(
                                                                    variant.clientKey,
                                                                    {
                                                                        low_stock_threshold:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </Field>
                                                </div>

                                                <div className="flex flex-wrap items-center justify-between gap-3">
                                                    <label className="flex items-center gap-2.5 text-sm text-ink-soft">
                                                        <Checkbox
                                                            checked={
                                                                variant.is_active
                                                            }
                                                            onCheckedChange={(
                                                                checked,
                                                            ) =>
                                                                updateVariant(
                                                                    variant.clientKey,
                                                                    {
                                                                        is_active:
                                                                            checked ===
                                                                            true,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        Active on the storefront
                                                    </label>
                                                    {(errors[
                                                        `variants.${index}.options`
                                                    ] ||
                                                        errors[
                                                            `variants.${index}.id`
                                                        ]) && (
                                                        <p
                                                            role="alert"
                                                            className="text-[13px] font-medium text-danger-600"
                                                        >
                                                            {errors[
                                                                `variants.${index}.options`
                                                            ] ??
                                                                errors[
                                                                    `variants.${index}.id`
                                                                ]}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    {errors.variants && (
                                        <p
                                            role="alert"
                                            className="text-[13px] font-medium text-danger-600"
                                        >
                                            {errors.variants}
                                        </p>
                                    )}

                                    <Field
                                        label="Stock note"
                                        htmlFor="product-stock-note"
                                        optional
                                        error={errors.stock_note}
                                        hint="Saved on the stock movements created by this save (for new variants or changed stock)."
                                    >
                                        <Input
                                            id="product-stock-note"
                                            value={form.data.stock_note}
                                            maxLength={255}
                                            placeholder="e.g. Opening stock from supplier delivery"
                                            onChange={(event) =>
                                                form.setData(
                                                    'stock_note',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </CardContent>
                            </Card>
                        </div>

                        <div className="grid grid-cols-1 gap-5">
                            <Card>
                                <CardHeader>
                                    <CardTitle>Publishing</CardTitle>
                                    <CardDescription>
                                        Where this product lives and whether
                                        shoppers can see it.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-4">
                                    <Field
                                        label="Category"
                                        htmlFor="product-category"
                                        required
                                        error={errors.category_id}
                                    >
                                        <select
                                            id="product-category"
                                            className={selectClass}
                                            value={form.data.category_id}
                                            onChange={(event) =>
                                                form.setData(
                                                    'category_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Choose a category
                                            </option>
                                            {category_tree.map((root) => (
                                                <optgroup
                                                    key={root.id}
                                                    label={`${root.name}${root.is_active ? '' : ' (hidden)'}`}
                                                >
                                                    <option value={root.id}>
                                                        {root.name}
                                                        {root.is_active
                                                            ? ''
                                                            : ' (hidden)'}
                                                    </option>
                                                    {root.children.map(
                                                        (child) => (
                                                            <option
                                                                key={child.id}
                                                                value={child.id}
                                                            >
                                                                {child.name}
                                                                {child.is_active
                                                                    ? ''
                                                                    : ' (hidden)'}
                                                            </option>
                                                        ),
                                                    )}
                                                </optgroup>
                                            ))}
                                        </select>
                                    </Field>

                                    <Field
                                        label="Status"
                                        htmlFor="product-status"
                                        required
                                        error={errors.status}
                                        hint="Draft products stay hidden from the storefront."
                                    >
                                        <select
                                            id="product-status"
                                            className={selectClass}
                                            value={form.data.status}
                                            onChange={(event) =>
                                                form.setData(
                                                    'status',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="draft">Draft</option>
                                            <option value="published">
                                                Published
                                            </option>
                                        </select>
                                    </Field>

                                    <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle/40 px-3.5 py-3 text-sm text-ink-soft">
                                        <Checkbox
                                            className="mt-0.5"
                                            checked={form.data.is_featured}
                                            onCheckedChange={(checked) =>
                                                form.setData(
                                                    'is_featured',
                                                    checked === true,
                                                )
                                            }
                                        />
                                        <span>
                                            <span className="flex items-center gap-1.5 font-medium text-ink">
                                                <Star
                                                    aria-hidden="true"
                                                    className="size-3.5 text-warning-500"
                                                />
                                                Featured product
                                            </span>
                                            <span className="mt-0.5 block text-xs leading-relaxed text-muted">
                                                Highlighted on the home page and
                                                catalogue.
                                            </span>
                                        </span>
                                    </label>

                                    {product !== null && (
                                        <div className="rounded-xl border border-line bg-surface-subtle/40 px-3.5 py-3 text-xs leading-relaxed text-muted">
                                            Storefront path:{' '}
                                            <span className="font-mono text-ink-soft">
                                                {product.url}
                                            </span>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>Search and social</CardTitle>
                                    <CardDescription>
                                        Controls how this product appears in
                                        Google results and when its link is
                                        shared on WhatsApp, Facebook or X. Leave
                                        both blank to use the product name and
                                        short description automatically.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-4">
                                    <Field
                                        label="Meta title"
                                        htmlFor="product-meta-title"
                                        optional
                                        error={errors.meta_title}
                                        hint={`${metaTitleLength} / 60 recommended characters. Defaults to the product name.`}
                                    >
                                        <Input
                                            id="product-meta-title"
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
                                        htmlFor="product-meta-description"
                                        optional
                                        error={errors.meta_description}
                                        hint={`${metaDescriptionLength} / 160 recommended characters. Defaults to the short description.`}
                                    >
                                        <Textarea
                                            id="product-meta-description"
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
                                            : product !== null
                                              ? 'Save product'
                                              : 'Create product'}
                                    </Button>
                                    <div className="flex flex-wrap gap-2.5">
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="flex-1"
                                        >
                                            <Link href="/admin/products">
                                                Back to products
                                            </Link>
                                        </Button>
                                        {product !== null && (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="flex-1"
                                            >
                                                <a
                                                    href={`/admin/products/${product.id}/preview`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    Preview on website
                                                </a>
                                            </Button>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </form>

                {product !== null && (
                    <>
                        <ImageManager product={product} />
                        <StockManager
                            product={product}
                            movements={stock_movements}
                        />
                        <DangerZone product={product} />
                    </>
                )}
            </div>
        </AdminLayout>
    );
}

function ImageManager({ product }: { product: ProductPayload }) {
    const upload = useForm<{
        images: File[];
        alt_text: string;
        primary_index: number | null;
    }>({
        images: [],
        alt_text: '',
        primary_index: null,
    });

    const submitUpload = (event: FormEvent) => {
        event.preventDefault();

        upload.post(`/admin/products/${product.id}/images`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => upload.reset(),
        });
    };

    const uploadError =
        (upload.errors as Record<string, string | undefined>)['images'] ??
        upload.errors.images;

    return (
        <Card>
            <CardHeader>
                <CardTitle>Images</CardTitle>
                <CardDescription>
                    Upload up to 10 JPG, PNG or WebP images at once (5 MB each).
                    WebP and JPEG derivatives are generated automatically. Pick
                    which uploaded image should be the primary one; the first
                    image on a new product becomes primary by default.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid grid-cols-1 gap-6">
                <form
                    onSubmit={submitUpload}
                    className="grid grid-cols-1 gap-4 rounded-2xl border border-line bg-surface-subtle/50 p-4 sm:p-5"
                >
                    <FileUpload
                        label="Drop images here, or browse"
                        hint="JPG, PNG or WebP · up to 10 images · 5 MB each"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        files={upload.data.images}
                        onChange={(files) => {
                            upload.setData('images', files);
                            if (
                                upload.data.primary_index !== null &&
                                upload.data.primary_index >= files.length
                            ) {
                                upload.setData('primary_index', null);
                            }
                        }}
                        error={uploadError}
                    />
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                        <Field
                            label="Alt text (optional)"
                            htmlFor="image-alt-text"
                            error={upload.errors.alt_text}
                            hint="Describe the image for search engines and screen readers. Applied to every image in this upload; you can edit each one below."
                        >
                            <Input
                                id="image-alt-text"
                                value={upload.data.alt_text}
                                maxLength={255}
                                placeholder="e.g. Nebula pod kit in midnight blue"
                                onChange={(event) =>
                                    upload.setData(
                                        'alt_text',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Button
                            type="submit"
                            variant="secondary"
                            disabled={
                                upload.processing ||
                                upload.data.images.length === 0
                            }
                        >
                            <ImagePlus aria-hidden="true" />
                            {upload.processing
                                ? 'Uploading…'
                                : upload.data.images.length > 1
                                  ? `Upload ${upload.data.images.length} images`
                                  : 'Upload image'}
                        </Button>
                    </div>
                    {upload.data.images.length > 0 && (
                        <fieldset className="grid grid-cols-1 gap-2">
                            <legend className="text-sm font-medium text-ink-soft">
                                Primary image for this upload
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                {upload.data.images.map((file, index) => (
                                    <label
                                        key={`${file.name}-${index}`}
                                        className="inline-flex cursor-pointer items-center gap-2 rounded-full border border-line bg-surface px-3 py-1.5 text-xs text-ink-soft has-[:checked]:border-electric-500 has-[:checked]:bg-electric-50 has-[:checked]:text-electric-700"
                                    >
                                        <input
                                            type="radio"
                                            name="primary_index"
                                            className="accent-electric-500"
                                            checked={
                                                upload.data.primary_index ===
                                                index
                                            }
                                            onChange={() =>
                                                upload.setData(
                                                    'primary_index',
                                                    index,
                                                )
                                            }
                                        />
                                        <span className="max-w-[180px] truncate">
                                            {file.name}
                                        </span>
                                    </label>
                                ))}
                                <label className="inline-flex cursor-pointer items-center gap-2 rounded-full border border-line bg-surface px-3 py-1.5 text-xs text-muted has-[:checked]:border-electric-500 has-[:checked]:bg-electric-50 has-[:checked]:text-electric-700">
                                    <input
                                        type="radio"
                                        name="primary_index"
                                        className="accent-electric-500"
                                        checked={
                                            upload.data.primary_index === null
                                        }
                                        onChange={() =>
                                            upload.setData(
                                                'primary_index',
                                                null,
                                            )
                                        }
                                    />
                                    Keep current primary
                                </label>
                            </div>
                        </fieldset>
                    )}
                </form>

                {product.images.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-6 text-center text-sm text-muted">
                        No images yet. The first image you upload becomes the
                        primary automatically.
                    </p>
                ) : (
                    <ul className="grid grid-cols-1 gap-3">
                        {product.images.map((image, index) => (
                            <ImageRow
                                key={image.id}
                                productId={product.id}
                                image={image}
                                index={index}
                                total={product.images.length}
                            />
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

function ImageRow({
    productId,
    image,
    index,
    total,
}: {
    productId: number;
    image: ProductImagePayload;
    index: number;
    total: number;
}) {
    const altForm = useForm({ alt_text: image.alt ?? '' });

    const saveAlt = (event: FormEvent) => {
        event.preventDefault();

        altForm.patch(`/admin/products/${productId}/images/${image.id}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => altForm.setDefaults(),
        });
    };

    const makePrimary = () => {
        router.post(
            `/admin/products/${productId}/images/${image.id}/primary`,
            {},
            { preserveScroll: true },
        );
    };

    const move = (direction: 'up' | 'down') => {
        router.post(
            `/admin/products/${productId}/images/${image.id}/move`,
            { direction },
            { preserveScroll: true },
        );
    };

    const remove = async () => {
        const confirmed = await confirmAction({
            title: 'Remove this image?',
            description:
                'The image will be removed from the product. This cannot be undone.',
            confirmLabel: 'Remove image',
        });

        if (confirmed) {
            router.delete(`/admin/products/${productId}/images/${image.id}`, {
                preserveScroll: true,
            });
        }
    };

    return (
        <li className="grid grid-cols-1 gap-4 rounded-2xl border border-line bg-surface p-4 sm:grid-cols-[150px_minmax(0,1fr)]">
            <div className="aspect-[4/3] w-full overflow-hidden rounded-xl border border-line bg-surface-subtle">
                <ProductImage
                    image={image}
                    sizes="160px"
                    className="block h-full w-full [&_img]:h-full [&_img]:w-full [&_img]:object-cover"
                />
            </div>

            <div className="grid min-w-0 gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    {image.is_primary && (
                        <Badge variant="brand">
                            <Star aria-hidden="true" className="size-3" />
                            Primary
                        </Badge>
                    )}
                    <span className="font-mono text-[11px] text-muted">
                        {image.width}×{image.height}px · Position {index + 1} of{' '}
                        {total}
                    </span>
                </div>

                <form onSubmit={saveAlt} className="grid gap-2">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-start">
                        <Field
                            className="min-w-0 flex-1"
                            label="Alt text"
                            htmlFor={`image-alt-${image.id}`}
                            required
                        >
                            <Input
                                id={`image-alt-${image.id}`}
                                value={altForm.data.alt_text}
                                maxLength={255}
                                aria-invalid={
                                    altForm.errors.alt_text ? true : undefined
                                }
                                aria-describedby={
                                    altForm.errors.alt_text
                                        ? `image-alt-${image.id}-error`
                                        : undefined
                                }
                                onChange={(event) =>
                                    altForm.setData(
                                        'alt_text',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            className="sm:mt-[25px]"
                            disabled={altForm.processing || !altForm.isDirty}
                        >
                            {altForm.processing ? 'Saving…' : 'Save alt'}
                        </Button>
                    </div>
                    {altForm.errors.alt_text && (
                        <p
                            id={`image-alt-${image.id}-error`}
                            role="alert"
                            className="text-[13px] leading-snug font-medium text-danger-600"
                        >
                            {altForm.errors.alt_text}
                        </p>
                    )}
                </form>

                <div className="flex flex-wrap items-center gap-2">
                    {!image.is_primary && (
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={makePrimary}
                        >
                            Make primary
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        size="icon-sm"
                        aria-label={`Move ${image.alt || 'image'} up`}
                        disabled={index === 0}
                        onClick={() => move('up')}
                    >
                        <ArrowUp aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon-sm"
                        aria-label={`Move ${image.alt || 'image'} down`}
                        disabled={index === total - 1}
                        onClick={() => move('down')}
                    >
                        <ArrowDown aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="text-danger-600 hover:bg-danger-50 hover:text-danger-700"
                        onClick={remove}
                    >
                        <Trash2 aria-hidden="true" />
                        Remove
                    </Button>
                </div>
            </div>
        </li>
    );
}

function StockManager({
    product,
    movements,
}: {
    product: ProductPayload;
    movements: StockMovementRow[];
}) {
    const [variantId, setVariantId] = useState(() =>
        product.variants[0] ? String(product.variants[0].id) : '',
    );
    const [delta, setDelta] = useState('');
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | null>(null);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setError(null);

        if (variantId === '') {
            setError('Choose a variant to adjust.');

            return;
        }

        router.post(
            `/admin/variants/${variantId}/stock`,
            {
                delta: delta === '' ? null : delta,
                note: note.trim() === '' ? null : note.trim(),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setDelta('');
                    setNote('');
                },
                onError: (validationErrors) =>
                    setError(
                        validationErrors.delta ??
                            Object.values(validationErrors)[0] ??
                            'Could not adjust stock.',
                    ),
            },
        );
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>Stock adjustments</CardTitle>
                <CardDescription>
                    Adjust stock for a saved variant and keep an audit trail.
                    Every change creates a stock movement. Use the product
                    editor above for opening stock on new variants.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid grid-cols-1 gap-6">
                {product.variants.length === 0 ? (
                    <p className="text-sm text-muted">
                        Save the product first to manage its stock.
                    </p>
                ) : (
                    <form
                        onSubmit={submit}
                        className="grid grid-cols-1 gap-3 rounded-2xl border border-line bg-surface-subtle/50 p-4 sm:grid-cols-[minmax(0,1.3fr)_140px_minmax(0,1.3fr)_auto] sm:items-end sm:p-5"
                    >
                        <Field label="Variant" htmlFor="stock-variant" required>
                            <select
                                id="stock-variant"
                                className={selectClass}
                                value={variantId}
                                onChange={(event) =>
                                    setVariantId(event.target.value)
                                }
                            >
                                {product.variants.map((variant) => (
                                    <option
                                        key={variant.id}
                                        value={String(variant.id)}
                                    >
                                        {variant.sku} — {variant.stock} in stock
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Change" htmlFor="stock-delta" required>
                            <Input
                                id="stock-delta"
                                type="number"
                                step="1"
                                inputMode="numeric"
                                value={delta}
                                placeholder="-2 or 12"
                                aria-invalid={error ? true : undefined}
                                aria-describedby={
                                    error ? 'stock-delta-error' : undefined
                                }
                                onChange={(event) => {
                                    setDelta(event.target.value);
                                    if (error !== null) {
                                        setError(null);
                                    }
                                }}
                            />
                        </Field>
                        <Field label="Note" htmlFor="stock-note" optional>
                            <Input
                                id="stock-note"
                                value={note}
                                maxLength={255}
                                placeholder="e.g. Damaged units, restock"
                                onChange={(event) =>
                                    setNote(event.target.value)
                                }
                            />
                        </Field>
                        <Button type="submit" variant="secondary">
                            Apply
                        </Button>
                        {error && (
                            <p
                                id="stock-delta-error"
                                role="alert"
                                className="text-[13px] leading-snug font-medium text-danger-600 sm:col-span-full"
                            >
                                {error}
                            </p>
                        )}
                    </form>
                )}

                {movements.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-5 text-center text-sm text-muted">
                        No stock movements yet. Opening stock and edits made in
                        the product editor are recorded here.
                    </p>
                ) : (
                    <div className="overflow-hidden rounded-2xl border border-line">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>When</TableHead>
                                    <TableHead>SKU</TableHead>
                                    <TableHead>Change</TableHead>
                                    <TableHead>Stock after</TableHead>
                                    <TableHead>Reason</TableHead>
                                    <TableHead>Note</TableHead>
                                    <TableHead>By</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {movements.map((movement) => (
                                    <TableRow key={movement.id}>
                                        <TableCell className="font-mono text-[11px] whitespace-nowrap">
                                            {movement.created_at ?? '—'}
                                        </TableCell>
                                        <TableCell className="font-mono text-[11px] whitespace-nowrap text-ink">
                                            {movement.sku ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <span
                                                className={cn(
                                                    'font-mono text-xs font-semibold',
                                                    movement.quantity > 0
                                                        ? 'text-success-700'
                                                        : 'text-danger-700',
                                                )}
                                            >
                                                {movement.quantity > 0
                                                    ? '+'
                                                    : ''}
                                                {movement.quantity}
                                            </span>
                                        </TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {movement.stock_after}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant="soft"
                                                className="capitalize"
                                            >
                                                {movement.reason.replaceAll(
                                                    '_',
                                                    ' ',
                                                )}
                                            </Badge>
                                        </TableCell>
                                        <TableCell
                                            className="max-w-[220px] truncate"
                                            title={movement.note ?? undefined}
                                        >
                                            {movement.note ?? '—'}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {movement.user ?? 'System'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}


function DangerZone({ product }: { product: ProductPayload }) {
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const totalStock = product.variants.reduce(
        (sum, variant) => sum + variant.stock,
        0,
    );

    const deleteProduct = async () => {
        if (deleting || totalStock > 0) {
            return;
        }

        const confirmed = await confirmAction({
            title: 'Delete this product?',
            description: `Delete “${product.name}”? Its variants and images will be removed permanently. This cannot be undone.`,
            confirmLabel: 'Delete product',
        });

        if (!confirmed) {
            return;
        }

        setDeleteError(null);
        setDeleting(true);
        router.delete(`/admin/products/${product.id}`, {
            preserveScroll: true,
            onError: (errors) =>
                setDeleteError(
                    errors.product ??
                        Object.values(errors)[0] ??
                        'Could not delete this product.',
                ),
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <Card className="border-danger-200">
            <CardHeader>
                <CardTitle>Danger zone</CardTitle>
                <CardDescription>
                    Deleting a product removes it, its variants and its images
                    permanently.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3">
                {totalStock > 0 ? (
                    <Alert variant="warning" title="This product still has stock">
                        It currently has {totalStock} unit
                        {totalStock === 1 ? '' : 's'} in stock. Set every
                        variant’s stock to 0 before deleting it, or switch it to
                        Draft to hide it from the shop.
                    </Alert>
                ) : (
                    <p className="text-sm leading-relaxed text-muted">
                        Products that are linked to existing orders can’t be
                        deleted. If that happens, switch the product to Draft
                        instead to hide it from the shop while keeping its
                        history.
                    </p>
                )}

                {deleteError && (
                    <Alert variant="danger" title="Product not deleted">
                        {deleteError}
                    </Alert>
                )}

                <div>
                    <Button
                        type="button"
                        variant="outline"
                        className="border-danger-200 text-danger-700 hover:bg-danger-50 hover:text-danger-700"
                        disabled={deleting || totalStock > 0}
                        onClick={deleteProduct}
                    >
                        <Trash2 aria-hidden="true" />
                        {deleting ? 'Deleting…' : 'Delete product'}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
