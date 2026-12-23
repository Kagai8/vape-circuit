import { ProductImage } from '@/components/storefront/product-image';
import {
    trackAddToCart,
    trackRemoveFromCart,
    type AnalyticsItem,
} from '@/lib/analytics';
import type { CartLine } from '@/types';
import { Link, router } from '@inertiajs/react';
import { ImageOff, Minus, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

interface CartLineRowProps {
    line: CartLine;
    compact?: boolean;
    onNavigate?: () => void;
}

export function cartLineAnalytics(
    line: CartLine,
    quantity = line.quantity,
): AnalyticsItem {
    return {
        item_id: line.sku || String(line.variant_id),
        item_name: line.product_name,
        item_variant: line.variant_name,
        price: line.unit_price,
        quantity,
    };
}

export function CartLineRow({
    line,
    compact = false,
    onNavigate,
}: CartLineRowProps) {
    const [busy, setBusy] = useState(false);
    const purchasable =
        line.available && line.max_quantity > 0 && line.stock > 0;

    const changeQuantity = (quantity: number) => {
        if (busy || quantity < 1 || quantity > line.max_quantity) {
            return;
        }

        const previousQuantity = line.quantity;
        const delta = Math.abs(quantity - previousQuantity);

        setBusy(true);
        router.patch(
            `/cart/items/${line.id}`,
            { quantity },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (delta > 0) {
                        if (quantity > previousQuantity) {
                            trackAddToCart(cartLineAnalytics(line, delta));
                        } else {
                            trackRemoveFromCart(cartLineAnalytics(line, delta));
                        }
                    }
                },
                onError: (errors) =>
                    toast.error(
                        errors.quantity ??
                            errors.cart ??
                            'Could not update the quantity. Please try again.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    };

    const remove = () => {
        if (busy) {
            return;
        }

        setBusy(true);
        router.delete(`/cart/items/${line.id}`, {
            preserveScroll: true,
            onSuccess: () => trackRemoveFromCart(cartLineAnalytics(line)),
            onError: (errors) =>
                toast.error(
                    errors.cart ??
                        errors.item ??
                        'Could not remove this item. Please try again.',
                ),
            onFinish: () => setBusy(false),
        });
    };

    return (
        <article
            className={[
                'vc-cart-line',
                compact ? 'is-compact' : '',
                line.issue ? 'has-issue' : '',
            ]
                .filter(Boolean)
                .join(' ')}
        >
            <Link
                href={line.product_url}
                className="vc-cart-line-media"
                onClick={onNavigate}
                tabIndex={-1}
                aria-hidden="true"
            >
                <ProductImage
                    image={line.image}
                    sizes="(max-width: 680px) 84px, 96px"
                    alt={line.product_name}
                />
                {line.image === null && (
                    <span className="vc-cart-line-noimg">
                        <ImageOff aria-hidden="true" className="size-4" />
                    </span>
                )}
            </Link>

            <div className="vc-cart-line-body">
                <div className="vc-cart-line-head">
                    <div className="vc-cart-line-title">
                        <Link
                            href={line.product_url}
                            className="vc-cart-line-name"
                            onClick={onNavigate}
                        >
                            {line.product_name}
                        </Link>
                        <p className="vc-cart-line-meta">
                            {line.variant_name ?? 'Default'}
                            {line.variant_name ? ' · ' : ''}
                            {line.sku}
                        </p>
                    </div>
                    <button
                        type="button"
                        className="vc-cart-remove"
                        onClick={remove}
                        disabled={busy}
                        aria-label={`Remove ${line.product_name} from cart`}
                    >
                        <Trash2 aria-hidden="true" className="size-4" />
                    </button>
                </div>

                {line.issue && line.issue_message && (
                    <p className="vc-cart-issue" role="alert">
                        {line.issue_message}
                    </p>
                )}

                <div className="vc-cart-line-foot">
                    <div
                        className="vc-qty"
                        role="group"
                        aria-label={`Quantity for ${line.product_name}`}
                    >
                        <button
                            type="button"
                            onClick={() => changeQuantity(line.quantity - 1)}
                            disabled={
                                busy || !purchasable || line.quantity <= 1
                            }
                            aria-label={`Decrease quantity of ${line.product_name}`}
                        >
                            <Minus aria-hidden="true" className="size-3.5" />
                        </button>
                        <span aria-live="polite" aria-atomic="true">
                            {line.quantity}
                        </span>
                        <button
                            type="button"
                            onClick={() => changeQuantity(line.quantity + 1)}
                            disabled={
                                busy ||
                                !purchasable ||
                                line.quantity >= line.max_quantity
                            }
                            aria-label={`Increase quantity of ${line.product_name}`}
                        >
                            <Plus aria-hidden="true" className="size-3.5" />
                        </button>
                    </div>

                    <div className="vc-cart-line-price">
                        <span className="vc-cart-line-total">
                            {line.line_total_label}
                        </span>
                        <span className="vc-cart-line-unit">
                            {line.unit_price_label} each
                        </span>
                    </div>
                </div>
            </div>
        </article>
    );
}
