import type { StorefrontAnalytics } from '@/types';

declare global {
    interface Window {
        dataLayer?: unknown[];
        gtag?: (...args: unknown[]) => void;
    }
}

export interface AnalyticsItem {
    item_id: string;
    item_name: string;
    item_variant?: string | null;
    item_brand?: string | null;
    item_category?: string | null;
    price: number;
    quantity: number;
}

export interface PurchasePayload {
    transaction_id: string;
    value: number;
    shipping: number;
    currency: string;
    items: Array<{
        item_id: string;
        item_name: string;
        item_variant?: string | null;
        price: number;
        quantity: number;
    }>;
}

let enabled = false;
let lastPageViewKey: string | null = null;
let lastPageViewAt = 0;
const firedPurchases = new Set<string>();

export function configureAnalytics(config?: StorefrontAnalytics | null): void {
    enabled = Boolean(
        config?.enabled &&
        config.ga4_id &&
        /^G-[A-Z0-9]+$/i.test(config.ga4_id),
    );
}

function safeItem(item: AnalyticsItem): AnalyticsItem {
    const cleaned: AnalyticsItem = {
        item_id: String(item.item_id),
        item_name: String(item.item_name),
        price: Number(item.price) || 0,
        quantity: Math.max(1, Number(item.quantity) || 1),
    };

    if (item.item_variant) {
        cleaned.item_variant = String(item.item_variant);
    }

    if (item.item_brand) {
        cleaned.item_brand = String(item.item_brand);
    }

    if (item.item_category) {
        cleaned.item_category = String(item.item_category);
    }

    return cleaned;
}

function cleanItems(items: AnalyticsItem[]): AnalyticsItem[] {
    return items.map(safeItem);
}

function totalValue(items: AnalyticsItem[]): number {
    return (
        Math.round(
            items.reduce(
                (sum, item) =>
                    sum +
                    (Number(item.price) || 0) * (Number(item.quantity) || 0),
                0,
            ) * 100,
        ) / 100
    );
}

export function trackEvent(
    name: string,
    params: Record<string, unknown> = {},
): void {
    if (!enabled || typeof window === 'undefined' || !window.gtag) {
        return;
    }

    window.gtag('event', name, params);
}

function absoluteUrl(pathOrUrl: string): string {
    try {
        return new URL(pathOrUrl, window.location.origin).toString();
    } catch {
        return window.location.href;
    }
}

export function trackPageView(pathOrUrl: string, title?: string): void {
    if (!enabled || typeof window === 'undefined') {
        return;
    }

    const url = absoluteUrl(pathOrUrl);
    const parsed = new URL(url);
    const key = `${parsed.pathname}${parsed.search}`;
    const now = Date.now();

    if (key === lastPageViewKey && now - lastPageViewAt < 750) {
        return;
    }

    lastPageViewKey = key;
    lastPageViewAt = now;

    trackEvent('page_view', {
        page_location: parsed.toString(),
        page_path: key,
        page_title: title || document.title,
    });
}

export function trackViewItem(item: AnalyticsItem): void {
    trackEvent('view_item', {
        currency: 'KES',
        value: totalValue([item]),
        items: cleanItems([item]),
    });
}

export function trackAddToCart(item: AnalyticsItem): void {
    trackEvent('add_to_cart', {
        currency: 'KES',
        value: totalValue([item]),
        items: cleanItems([item]),
    });
}

export function trackRemoveFromCart(item: AnalyticsItem): void {
    trackEvent('remove_from_cart', {
        currency: 'KES',
        value: totalValue([item]),
        items: cleanItems([item]),
    });
}

export function trackBeginCheckout(
    items: AnalyticsItem[],
    value?: number,
): void {
    trackEvent('begin_checkout', {
        currency: 'KES',
        value: value ?? totalValue(items),
        items: cleanItems(items),
    });
}

export function trackAddShippingInfo(
    items: AnalyticsItem[],
    shippingTier: string,
    value?: number,
): void {
    trackEvent('add_shipping_info', {
        currency: 'KES',
        value: value ?? totalValue(items),
        shipping_tier: shippingTier,
        items: cleanItems(items),
    });
}

export function trackAddPaymentInfo(
    items: AnalyticsItem[],
    paymentType: string,
    value?: number,
): void {
    trackEvent('add_payment_info', {
        currency: 'KES',
        value: value ?? totalValue(items),
        payment_type: paymentType,
        items: cleanItems(items),
    });
}

export function trackPurchaseOnce(payload?: PurchasePayload | null): void {
    if (!enabled || !payload || !payload.transaction_id) {
        return;
    }

    const guardKey = `vc_ga_purchase_${payload.transaction_id}`;

    if (firedPurchases.has(guardKey)) {
        return;
    }

    try {
        if (window.localStorage.getItem(guardKey) === '1') {
            firedPurchases.add(guardKey);
            return;
        }
    } catch {
        // Storage can be unavailable in private mode; the in-memory guard still holds.
    }

    firedPurchases.add(guardKey);

    try {
        window.localStorage.setItem(guardKey, '1');
    } catch {
        // Ignore storage failures.
    }

    trackEvent('purchase', {
        transaction_id: payload.transaction_id,
        value: payload.value,
        shipping: payload.shipping,
        currency: payload.currency || 'KES',
        items: payload.items.map((item) => {
            const cleaned: {
                item_id: string;
                item_name: string;
                item_variant?: string;
                price: number;
                quantity: number;
            } = {
                item_id: String(item.item_id),
                item_name: String(item.item_name),
                price: Number(item.price) || 0,
                quantity: Math.max(1, Number(item.quantity) || 1),
            };

            if (item.item_variant) {
                cleaned.item_variant = String(item.item_variant);
            }

            return cleaned;
        }),
    });
}
