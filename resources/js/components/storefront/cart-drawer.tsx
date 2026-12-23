import { useCartUI } from '@/components/storefront/cart-context';
import {
    CartLineRow,
    cartLineAnalytics,
} from '@/components/storefront/cart-line';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { trackRemoveFromCart } from '@/lib/analytics';
import type { SharedPageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, ShoppingBag } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

export function CartDrawer() {
    const { open, setOpen } = useCartUI();
    const cart = usePage<SharedPageProps>().props.cart;
    const [clearing, setClearing] = useState(false);
    const close = () => setOpen(false);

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

    const countLabel = `${cart.count} ${cart.count === 1 ? 'item' : 'items'}`;

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetContent side="right" className="vc-cart-drawer vc-surface">
                <SheetHeader className="vc-cart-drawer-head">
                    <p className="vc-mono">Your cart</p>
                    <SheetTitle className="vc-cart-drawer-title">
                        {cart.count === 0 ? 'Cart' : countLabel}
                    </SheetTitle>
                    <SheetDescription className="sr-only">
                        Review the items in your cart before checking out.
                    </SheetDescription>
                </SheetHeader>

                {cart.items.length === 0 ? (
                    <div className="vc-cart-empty">
                        <span className="vc-cart-empty-icon" aria-hidden="true">
                            <ShoppingBag className="size-6" />
                        </span>
                        <h3>Your cart is empty</h3>
                        <p>
                            Browse the shop and add a device, pod or e-liquid to
                            get started.
                        </p>
                        <Link href="/shop" className="vc-pill" onClick={close}>
                            Browse the shop
                            <ArrowRight aria-hidden="true" className="size-4" />
                        </Link>
                    </div>
                ) : (
                    <>
                        <div className="vc-cart-drawer-lines">
                            {cart.items.map((line) => (
                                <CartLineRow
                                    key={line.id}
                                    line={line}
                                    compact
                                    onNavigate={close}
                                />
                            ))}
                        </div>

                        <div className="vc-cart-drawer-foot">
                            {cart.has_issues && (
                                <p className="vc-cart-drawer-warn" role="alert">
                                    Some items need attention before you can
                                    check out.
                                </p>
                            )}
                            <div className="vc-cart-drawer-subtotal">
                                <span>Subtotal</span>
                                <strong>{cart.subtotal_label}</strong>
                            </div>
                            <p className="vc-cart-drawer-note">
                                Delivery or free store pickup is chosen at
                                checkout. Prices and stock are confirmed there.
                            </p>
                            {cart.has_issues ? (
                                <button
                                    type="button"
                                    className="vc-pill w-full justify-center opacity-50"
                                    disabled
                                >
                                    Review cart to continue
                                </button>
                            ) : (
                                <Link
                                    href="/checkout"
                                    className="vc-pill w-full justify-center"
                                    onClick={close}
                                >
                                    Checkout
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </Link>
                            )}
                            <div className="vc-cart-drawer-links">
                                <Link href="/shop" onClick={close}>
                                    Continue shopping
                                </Link>
                                <Link href="/cart" onClick={close}>
                                    View full cart
                                </Link>
                                <button
                                    type="button"
                                    onClick={clearCart}
                                    disabled={clearing}
                                >
                                    {clearing ? 'Clearing…' : 'Clear cart'}
                                </button>
                            </div>
                        </div>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
