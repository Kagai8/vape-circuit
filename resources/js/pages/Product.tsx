import { SeoHead } from '@/components/seo-head';
import { useCartUI } from '@/components/storefront/cart-context';
import { ProductImage } from '@/components/storefront/product-image';
import { Spinner } from '@/components/ui/spinner';
import StorefrontLayout from '@/layouts/storefront-layout';
import { trackAddToCart, trackViewItem } from '@/lib/analytics';
import type { SharedPageProps } from '@/types';
import type {
    ProductDetail,
    ProductVariantPayload,
    SeoPayload,
} from '@/types/catalogue';
import { Link, router, usePage } from '@inertiajs/react';
import { Check, ImageOff, PackageX, ShoppingBag } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

interface ProductPageProps {
    product: ProductDetail;
    seo: SeoPayload;
    preview?: boolean;
    edit_url?: string | null;
}

function initialSelection(product: ProductDetail): Record<string, number> {
    const fallback = product.variants[0];
    const chosen =
        product.variants.find(
            (variant) => variant.id === product.default_variant_id,
        ) ?? fallback;

    if (!chosen) {
        return {};
    }

    const selection: Record<string, number> = {};

    product.option_groups.forEach((group) => {
        const value = chosen.options[String(group.id)];

        if (value != null) {
            selection[String(group.id)] = value;
        }
    });

    return selection;
}

function findVariant(
    product: ProductDetail,
    selection: Record<string, number>,
): ProductVariantPayload | null {
    if (product.option_groups.length === 0) {
        return (
            product.variants.find(
                (variant) => variant.id === product.default_variant_id,
            ) ??
            product.variants[0] ??
            null
        );
    }

    if (
        product.option_groups.some(
            (group) => selection[String(group.id)] == null,
        )
    ) {
        return null;
    }

    return (
        product.variants.find((variant) =>
            product.option_groups.every(
                (group) =>
                    variant.options[String(group.id)] ===
                    selection[String(group.id)],
            ),
        ) ?? null
    );
}

function descriptionParagraphs(description: string | null): string[] {
    if (!description) {
        return [];
    }

    return description
        .split(/\n+/)
        .map((part) => part.trim())
        .filter((part) => part !== '');
}

export default function Product({
    product,
    seo,
    preview = false,
    edit_url = null,
}: ProductPageProps) {
    const { storefront } = usePage<SharedPageProps>().props;
    const contactEmail = storefront.contact.email;
    const { openCart } = useCartUI();

    const [selection, setSelection] = useState<Record<string, number>>(() =>
        initialSelection(product),
    );
    const [adding, setAdding] = useState(false);
    const [activeImageId, setActiveImageId] = useState<number | null>(
        product.images[0]?.id ?? null,
    );

    useEffect(() => {
        setSelection(initialSelection(product));
        setActiveImageId(product.images[0]?.id ?? null);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [product.id]);

    const variant = useMemo(
        () => findVariant(product, selection),
        [product, selection],
    );

    const activeImage =
        product.images.find((image) => image.id === activeImageId) ??
        product.images[0] ??
        null;

    const paragraphs = descriptionParagraphs(product.description);

    const variantId = variant?.id;
    const variantSku = variant?.sku;
    const variantName = variant?.name;
    const variantPrice = variant?.price;

    useEffect(() => {
        if (preview || variantId == null || variantPrice == null) {
            return;
        }

        trackViewItem({
            item_id: variantSku || String(variantId),
            item_name: product.name,
            item_variant: variantName ?? '',
            item_category: product.category.name,
            price: variantPrice,
            quantity: 1,
        });
    }, [
        product.id,
        product.name,
        product.category.name,
        variantId,
        variantSku,
        variantName,
        variantPrice,
        preview,
    ]);

    const isValueAvailable = (groupId: number, valueId: number): boolean => {
        const trial = { ...selection, [String(groupId)]: valueId };

        return product.variants.some((candidate) =>
            product.option_groups.every((group) => {
                const wanted = trial[String(group.id)];

                return (
                    wanted != null &&
                    candidate.options[String(group.id)] === wanted
                );
            }),
        );
    };

    const inStock = variant?.in_stock ?? false;
    const lowStock = inStock && variant != null && variant.stock <= 5;
    const canAdd = !preview && variant != null && inStock && variant.is_active;
    const addToCart = () => {
        if (!variant || !canAdd || adding) {
            return;
        }

        setAdding(true);
        router.post(
            '/cart',
            { variant_id: variant.id, quantity: 1 },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (preview) {
                        return;
                    }

                    trackAddToCart({
                        item_id: variant.sku || String(variant.id),
                        item_name: product.name,
                        item_variant: variant.name,
                        item_category: product.category.name,
                        price: variant.price,
                        quantity: 1,
                    });
                    openCart();
                },
                onError: (errors) =>
                    toast.error(
                        errors.cart ??
                            errors.variant_id ??
                            errors.quantity ??
                            Object.values(errors)[0] ??
                            'Could not add this item to your cart.',
                    ),
                onFinish: () => setAdding(false),
            },
        );
    };
    const stockLabel =
        variant == null
            ? 'Unavailable'
            : !inStock
              ? 'Out of stock'
              : lowStock
                ? `Only ${variant.stock} left`
                : 'In stock';

    const compareAt =
        variant?.compare_at_price != null &&
        variant.compare_at_price > variant.price
            ? variant
            : null;

    const enquiryHref = `mailto:${contactEmail}?subject=${encodeURIComponent(
        `Order enquiry: ${product.name}${variant ? ` (${variant.sku})` : ''}`,
    )}`;

    return (
        <StorefrontLayout>
            <SeoHead
                title={seo.title}
                description={seo.description}
                canonical={seo.canonical}
                image={seo.image}
                imageAlt={seo.image_alt}
                type={seo.type}
                noindex={seo.noindex}
                jsonLd={seo.json_ld}
            />

            <div className="vc-surface">
                {preview && (
                    <div className="vc-preview-banner" role="status">
                        <div className="vc-wrap vc-preview-banner-inner">
                            <div className="vc-preview-banner-copy">
                                <span className="vc-preview-tag">
                                    Admin preview
                                </span>
                                <span>
                                    This is how “{product.name}” will look on
                                    the shop. Add to cart is disabled while
                                    previewing.
                                </span>
                            </div>
                            {edit_url && (
                                <Link
                                    href={edit_url}
                                    className="vc-preview-back"
                                >
                                    ← Back to edit product
                                </Link>
                            )}
                        </div>
                    </div>
                )}
                <div className="vc-pdp vc-wrap" id="top">
                    <nav aria-label="Breadcrumb" className="vc-cat-crumbs">
                        {product.breadcrumbs.map((crumb, index) => {
                            const isLast =
                                index === product.breadcrumbs.length - 1;

                            return (
                                <span key={crumb.url}>
                                    {index > 0 && <i aria-hidden="true">/</i>}
                                    {isLast ? (
                                        <span aria-current="page">
                                            {crumb.label}
                                        </span>
                                    ) : (
                                        <Link href={crumb.url}>
                                            {crumb.label}
                                        </Link>
                                    )}
                                </span>
                            );
                        })}
                    </nav>

                    <div className="vc-pdp-grid">
                        <div className="vc-pdp-gallery">
                            <div className="vc-pdp-stage">
                                {activeImage ? (
                                    <ProductImage
                                        key={activeImage.id}
                                        image={activeImage}
                                        sizes="(max-width: 900px) 94vw, 52vw"
                                        alt={activeImage.alt}
                                        priority
                                    />
                                ) : (
                                    <span className="vc-pdp-noimg">
                                        <ImageOff
                                            aria-hidden="true"
                                            className="size-6"
                                        />
                                        Photo coming soon
                                    </span>
                                )}
                                {product.is_featured && (
                                    <span className="vc-tag vc-tag--pdp">
                                        Featured
                                    </span>
                                )}
                            </div>

                            {product.images.length > 1 && (
                                <div className="vc-pdp-thumbs">
                                    {product.images.map((image) => (
                                        <button
                                            key={image.id}
                                            type="button"
                                            className={
                                                activeImage?.id === image.id
                                                    ? 'vc-pdp-thumb is-active'
                                                    : 'vc-pdp-thumb'
                                            }
                                            aria-label={`View image: ${image.alt}`}
                                            aria-pressed={
                                                activeImage?.id === image.id
                                            }
                                            onClick={() =>
                                                setActiveImageId(image.id)
                                            }
                                        >
                                            <ProductImage
                                                image={image}
                                                sizes="96px"
                                                alt={image.alt}
                                            />
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="vc-pdp-info">
                            <Link
                                href={product.category.url}
                                className="vc-mono vc-pdp-cat"
                            >
                                {product.category.parent
                                    ? `${product.category.parent.name} / ${product.category.name}`
                                    : product.category.name}
                            </Link>

                            <h1>{product.name}</h1>

                            {product.short_description && (
                                <p className="vc-pdp-lede">
                                    {product.short_description}
                                </p>
                            )}

                            <div className="vc-pdp-price-row">
                                <span className="vc-pdp-price">
                                    {variant
                                        ? variant.price_label
                                        : product.price_range.label}
                                </span>
                                {compareAt && variant && (
                                    <span className="vc-pdp-compare">
                                        {variant.compare_at_label}
                                    </span>
                                )}
                                {!variant && product.price_range.is_range && (
                                    <span className="vc-pdp-price-note">
                                        Select options for exact price
                                    </span>
                                )}
                            </div>

                            <p
                                className={`vc-pdp-stock ${inStock ? '' : 'is-out'}`}
                                aria-live="polite"
                            >
                                <i aria-hidden="true" />
                                {stockLabel}
                            </p>

                            {product.option_groups.length > 0 && (
                                <div className="vc-pdp-options">
                                    {product.option_groups.map((group) => (
                                        <fieldset
                                            key={group.id}
                                            className="vc-pdp-group"
                                        >
                                            <legend>
                                                <span>{group.name}</span>
                                                <small>
                                                    {
                                                        group.values.find(
                                                            (value) =>
                                                                value.id ===
                                                                selection[
                                                                    String(
                                                                        group.id,
                                                                    )
                                                                ],
                                                        )?.value
                                                    }
                                                </small>
                                            </legend>
                                            <div className="vc-pdp-opt-row">
                                                {group.values.map((value) => {
                                                    const selected =
                                                        selection[
                                                            String(group.id)
                                                        ] === value.id;
                                                    const available =
                                                        isValueAvailable(
                                                            group.id,
                                                            value.id,
                                                        );

                                                    return (
                                                        <button
                                                            key={value.id}
                                                            type="button"
                                                            className={[
                                                                'vc-pdp-opt',
                                                                selected
                                                                    ? 'is-selected'
                                                                    : '',
                                                                available
                                                                    ? ''
                                                                    : 'is-disabled',
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' ')}
                                                            aria-pressed={
                                                                selected
                                                            }
                                                            onClick={() =>
                                                                setSelection({
                                                                    ...selection,
                                                                    [String(
                                                                        group.id,
                                                                    )]:
                                                                        value.id,
                                                                })
                                                            }
                                                        >
                                                            {value.value}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </fieldset>
                                    ))}
                                </div>
                            )}

                            <div className="vc-pdp-buy">
                                <button
                                    type="button"
                                    className="vc-pdp-cta"
                                    disabled={!canAdd || adding}
                                    aria-disabled={!canAdd || adding}
                                    onClick={addToCart}
                                >
                                    {preview ? (
                                        'Preview only'
                                    ) : adding ? (
                                        <>
                                            <Spinner />
                                            Adding…
                                        </>
                                    ) : variant == null ? (
                                        'Select options'
                                    ) : !canAdd ? (
                                        'Out of stock'
                                    ) : (
                                        <>
                                            Add to cart
                                            <ShoppingBag
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                        </>
                                    )}
                                </button>
                                <a className="vc-ghost" href={enquiryHref}>
                                    Questions? Email us →
                                </a>
                            </div>

                            <dl className="vc-pdp-facts">
                                {variant && (
                                    <>
                                        <div>
                                            <dt>SKU</dt>
                                            <dd>{variant.sku}</dd>
                                        </div>
                                        <div>
                                            <dt>Availability</dt>
                                            <dd>
                                                {inStock
                                                    ? `${variant.stock} in stock`
                                                    : 'Out of stock'}
                                            </dd>
                                        </div>
                                    </>
                                )}
                                {variant?.name &&
                                    product.option_groups.length > 0 && (
                                        <div>
                                            <dt>Option</dt>
                                            <dd>{variant.name}</dd>
                                        </div>
                                    )}
                                <div>
                                    <dt>Category</dt>
                                    <dd>
                                        <Link href={product.category.url}>
                                            {product.category.name}
                                        </Link>
                                    </dd>
                                </div>
                            </dl>

                            {paragraphs.length > 0 && (
                                <div className="vc-pdp-desc">
                                    <h2>About this product</h2>
                                    {paragraphs.map((paragraph, index) => (
                                        <p key={index}>{paragraph}</p>
                                    ))}
                                </div>
                            )}

                            {product.attributes.length > 0 && (
                                <div className="vc-pdp-attrs">
                                    <h2>Specifications</h2>
                                    <dl>
                                        {product.attributes.map((attribute) => (
                                            <div key={attribute.slug}>
                                                <dt>{attribute.name}</dt>
                                                <dd>{attribute.value}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                </div>
                            )}

                            {!variant && product.variants.length > 0 && (
                                <p className="vc-pdp-warn">
                                    <PackageX
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    That combination is not available. Pick
                                    another option.
                                </p>
                            )}

                            {variant && inStock && (
                                <p className="vc-pdp-guest">
                                    <Check
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    Guest checkout · No account needed
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="vc-pdp-back">
                        <Link className="vc-arrow" href={product.category.url}>
                            ← More in {product.category.name}
                        </Link>
                    </div>
                </div>
            </div>
        </StorefrontLayout>
    );
}
