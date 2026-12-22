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
}

export interface CartSummary {
    count: number;
}

export interface StorefrontContact {
    email: string;
    location: string;
    hours: string;
    whatsapp: string | null;
}

export interface StorefrontShared {
    announcement: {
        text: string;
        href: string | null;
    } | null;
    contact: StorefrontContact;
}

export interface SharedPageProps {
    [key: string]: unknown;
    appName: string;
    auth: {
        user: AuthUser | null;
    };
    flash: FlashMessages;
    cart: CartSummary;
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
