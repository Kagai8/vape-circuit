import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useCartUI } from '@/components/storefront/cart-context';
import { ProductImage } from '@/components/storefront/product-image';
import { trackAddToCart } from '@/lib/analytics';
import type { ProductCard as ProductCardData } from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import { Check, Plus, ShoppingBag } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

export function ProductCard({ product }: { product: ProductCardData }) {
    const { openCart } = useCartUI();
    const variants = product.quick_add_variants ?? [];
    const [pickerOpen, setPickerOpen] = useState(false);
    const [addingId, setAddingId] = useState<number | null>(null);
    const [addedId, setAddedId] = useState<number | null>(null);

    const addVariant = (variantId: number) => {
        const variant = variants.find((item) => item.id === variantId);

        if (!variant || addingId !== null) {
            return;
        }

        setAddingId(variant.id);
        router.post(
            '/cart',
            { variant_id: variant.id, quantity: 1 },
            {
                preserveScroll: true,
                onSuccess: () => {
                    trackAddToCart({
                        item_id: variant.sku || String(variant.id),
                        item_name: product.name,
                        item_variant: variant.name ?? '',
                        item_category: product.category?.name ?? 'Catalogue',
                        price: variant.price,
                        quantity: 1,
                    });
                    setAddedId(variant.id);
                    setPickerOpen(false);
                    toast.success(`${product.name} added to your cart.`, {
                        description: variant.name
                            ? `${variant.name} · ${variant.price_label}`
                            : variant.price_label,
                    });
                    window.setTimeout(() => setAddedId(null), 1600);
                },
                onError: (errors) =>
                    toast.error(
                        errors.cart ??
                            errors.variant_id ??
                            errors.quantity ??
                            Object.values(errors)[0] ??
                            'Could not add this item to your cart.',
                    ),
                onFinish: () => setAddingId(null),
            },
        );
    };

    const handleQuickAdd = () => {
        if (!product.in_stock || variants.length === 0) {
            return;
        }

        if (variants.length === 1) {
            addVariant(variants[0].id);

            return;
        }

        setPickerOpen(true);
    };

    const justAdded =
        addedId !== null && variants.some((item) => item.id === addedId);

    return (
        <article className="vc-cat-card">
            <Link
                href={product.url}
                className="vc-cat-card-link"
                aria-label={product.name}
            >
                <div className="vc-ph">
                    {product.is_featured && (
                        <span className="vc-tag">Featured</span>
                    )}
                    {!product.in_stock && (
                        <span className="vc-tag vc-tag--muted">
                            Out of stock
                        </span>
                    )}
                    <ProductImage
                        image={product.image}
                        sizes="(max-width: 640px) 92vw, (max-width: 1100px) 44vw, 300px"
                        fallbackAlt={product.name}
                    />
                </div>
                <div className="vc-cat-card-body">
                    <div className="vc-cat-card-meta">
                        <span className="vc-mono">
                            {product.category?.name ?? 'Catalogue'}
                        </span>
                        {product.variant_count > 1 && (
                            <span className="vc-cat-card-count">
                                {product.variant_count} options
                            </span>
                        )}
                    </div>
                    <h3>{product.name}</h3>
                    {product.short_description && (
                        <p>{product.short_description}</p>
                    )}
                </div>
            </Link>
            <div className="vc-cat-card-actions">
                <div className="vc-cat-card-foot">
                    <span className="vc-cat-card-price">
                        {product.price.label}
                    </span>
                    <Link
                        href={product.url}
                        className="vc-go"
                        aria-label={`View ${product.name}`}
                    >
                        →
                    </Link>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant={justAdded ? 'outline' : 'primary'}
                    className="vc-cat-card-add"
                    disabled={!product.in_stock || variants.length === 0}
                    onClick={handleQuickAdd}
                >
                    {addingId !== null ? (
                        <Spinner />
                    ) : justAdded ? (
                        <Check aria-hidden="true" className="size-4" />
                    ) : (
                        <Plus aria-hidden="true" className="size-4" />
                    )}
                    {!product.in_stock
                        ? 'Out of stock'
                        : justAdded
                          ? 'Added'
                          : 'Add to cart'}
                </Button>
            </div>

            <Dialog open={pickerOpen} onOpenChange={setPickerOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Choose an option</DialogTitle>
                        <DialogDescription>
                            {product.name} — pick the variant you want to add.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid max-h-[50vh] gap-2 overflow-y-auto pr-1">
                        {variants.map((variant) => (
                            <button
                                key={variant.id}
                                type="button"
                                disabled={!variant.in_stock || addingId !== null}
                                onClick={() => addVariant(variant.id)}
                                className="flex items-center justify-between gap-3 rounded-xl border border-[rgba(11,30,53,0.12)] bg-white px-3.5 py-3 text-left transition-colors hover:border-[#0B66FF] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span className="min-w-0">
                                    <strong className="block truncate text-sm font-semibold text-[#0B1E35]">
                                        {variant.name ?? 'Standard'}
                                    </strong>
                                    <small className="mt-0.5 block text-xs text-[#5B6B7F]">
                                        {variant.in_stock
                                            ? `${variant.stock} in stock`
                                            : 'Out of stock'}
                                    </small>
                                </span>
                                <span className="inline-flex shrink-0 items-center gap-2 text-sm font-semibold text-[#0B1E35]">
                                    {addingId === variant.id ? (
                                        <Spinner />
                                    ) : (
                                        <ShoppingBag
                                            aria-hidden="true"
                                            className="size-4 text-[#0B66FF]"
                                        />
                                    )}
                                    {variant.price_label}
                                </span>
                            </button>
                        ))}
                    </div>
                    <p className="text-xs text-[#5B6B7F]">
                        Adding opens your cart so you can keep shopping or
                        check out.
                    </p>
                </DialogContent>
            </Dialog>
        </article>
    );
}
