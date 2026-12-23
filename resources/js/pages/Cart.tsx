import { SeoHead } from '@/components/seo-head';
import {
    CartLineRow,
    cartLineAnalytics,
} from '@/components/storefront/cart-line';
import StorefrontLayout from '@/layouts/storefront-layout';
import { trackRemoveFromCart } from '@/lib/analytics';
import type { SharedPageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Lock, ShoppingBag, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

export default function Cart() {
    const cart = usePage<SharedPageProps>().props.cart;
    const [clearing, setClearing] = useState(false);

    const clearCart = () => {
        if (clearing) {
            return;
        }

        const removed = cart.items.map((line) => cartLineAnalytics(line));

        setClearing(true);
        router.delete('/cart', {
            preserveScroll: true,
            onSuccess: () =>
                removed.forEach((item) => trackRemoveFromCart(item)),
            onError: (errors) =>
                toast.error(
                    errors.cart ??
                        'Could not clear the cart. Please try again.',
                ),
            onFinish: () => setClearing(false),
        });
    };

    return (
        <StorefrontLayout>
            <SeoHead
                title="Your cart"
                description="Review the items in your Vape Circuit cart."
                noindex
            />

            <section className="vc-cart-page vc-surface">
                <div className="vc-wrap">
                    <header className="vc-cart-head">
                        <p className="vc-mono">Cart</p>
                        <h1>Your cart</h1>
                        <p className="vc-cart-head-sub">
                            {cart.count === 0
                                ? 'Nothing here yet.'
                                : `${cart.count} ${cart.count === 1 ? 'item' : 'items'} ready when you are. Delivery or free store pickup is chosen at checkout.`}
                        </p>
                    </header>

                    {cart.items.length === 0 ? (
                        <div className="vc-cart-empty-page">
                            <span
                                className="vc-cart-empty-icon"
                                aria-hidden="true"
                            >
                                <ShoppingBag className="size-7" />
                            </span>
                            <h2>Your cart is empty</h2>
                            <p>
                                Browse the shop and add a device, pod or
                                e-liquid to get started.
                            </p>
                            <Link href="/shop" className="vc-pill">
                                Browse the shop
                                <ArrowRight
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </Link>
                        </div>
                    ) : (
                        <div className="vc-cart-layout">
                            <div className="vc-cart-lines-card">
                                {cart.items.map((line) => (
                                    <CartLineRow key={line.id} line={line} />
                                ))}
                            </div>

                            <aside
                                className="vc-cart-summary"
                                aria-label="Order summary"
                            >
                                <div className="vc-cart-summary-card">
                                    <h2>Order summary</h2>
                                    <dl className="vc-cart-summary-rows">
                                        <div>
                                            <dt>Subtotal</dt>
                                            <dd>{cart.subtotal_label}</dd>
                                        </div>
                                        <div>
                                            <dt>Delivery or pickup</dt>
                                            <dd>Chosen at checkout</dd>
                                        </div>
                                    </dl>
                                    <div className="vc-cart-summary-total">
                                        <span>Estimated total</span>
                                        <strong>{cart.subtotal_label}</strong>
                                    </div>

                                    {cart.has_issues ? (
                                        <>
                                            <p
                                                className="vc-cart-summary-warn"
                                                role="alert"
                                            >
                                                Some items need attention before
                                                you can check out. Lower the
                                                quantity or remove the item
                                                highlighted above.
                                            </p>
                                            <button
                                                type="button"
                                                className="vc-pill vc-pill--block"
                                                disabled
                                            >
                                                Checkout unavailable
                                            </button>
                                        </>
                                    ) : (
                                        <Link
                                            href="/checkout"
                                            className="vc-pill vc-pill--block"
                                        >
                                            Continue to checkout
                                            <ArrowRight
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                        </Link>
                                    )}

                                    <Link
                                        href="/shop"
                                        className="vc-cart-continue"
                                    >
                                        Continue shopping
                                    </Link>

                                    <ul className="vc-cart-trust">
                                        <li>
                                            <Lock
                                                aria-hidden="true"
                                                className="size-3.5"
                                            />
                                            Prices and stock are re-checked when
                                            you place the order.
                                        </li>
                                        <li>
                                            <Lock
                                                aria-hidden="true"
                                                className="size-3.5"
                                            />
                                            Secure hosted checkout after you
                                            order — stock is held for 30 minutes
                                            while you pay.
                                        </li>
                                    </ul>

                                    <button
                                        type="button"
                                        className="vc-cart-clear"
                                        onClick={clearCart}
                                        disabled={clearing}
                                    >
                                        <Trash2
                                            aria-hidden="true"
                                            className="size-3.5"
                                        />
                                        {clearing ? 'Clearing…' : 'Clear cart'}
                                    </button>
                                </div>
                            </aside>
                        </div>
                    )}
                </div>
            </section>
        </StorefrontLayout>
    );
}
