import type { ProductImagePayload } from '@/types/catalogue';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    roles: string[];
    permissions: string[];
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
    info?: string | null;
    detail?: string | null;
}

export type CartIssue =
    'unavailable' | 'out_of_stock' | 'insufficient_stock' | 'quantity_limit';

export interface CartLine {
    id: number;
    variant_id: number;
    product_id: number;
    product_name: string;
    product_url: string;
    variant_name: string | null;
    sku: string;
    image: ProductImagePayload | null;
    unit_price: number;
    unit_price_label: string;
    compare_at_price: number | null;
    quantity: number;
    line_total: number;
    line_total_label: string;
    stock: number;
    max_quantity: number;
    available: boolean;
    issue: CartIssue | null;
    issue_message: string | null;
}

export interface CartSnapshot {
    items: CartLine[];
    count: number;
    item_count: number;
    line_count: number;
    subtotal: number;
    subtotal_label: string;
    currency: string;
    max_quantity: number;
    has_issues: boolean;
}

export interface StorefrontContact {
    email: string;
    location: string;
    hours: string;
    whatsapp: string | null;
}

export interface StorefrontNavLink {
    label: string;
    href: string;
}

export interface StorefrontNavigation {
    header: StorefrontNavLink[];
    footer: StorefrontNavLink[];
    pages: StorefrontNavLink[];
}

export interface StorefrontSocialLink {
    network: string;
    label: string;
    href: string;
}

export interface StorefrontAnalytics {
    ga4_id: string | null;
    enabled: boolean;
}

export interface StorefrontShared {
    announcement: {
        text: string;
        href: string | null;
    } | null;
    contact: StorefrontContact;
    navigation: StorefrontNavigation;
    social: StorefrontSocialLink[];
    analytics: StorefrontAnalytics;
}

export interface SharedPageProps {
    [key: string]: unknown;
    appName: string;
    auth: {
        user: AuthUser | null;
    };
    flash: FlashMessages;
    cart: CartSnapshot;
    storefront: StorefrontShared;
}

export interface NavItem {
    label: string;
    href: string;
    soon?: boolean;
}

export interface PasskeyItem {
    id: string;
    name: string;
    created_at: string | null;
    last_used_at: string | null;
}
