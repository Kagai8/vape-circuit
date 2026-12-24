import type { CartSnapshot } from '@/types';
import type { ProductImagePayload } from '@/types/catalogue';
import type { SmsStatusPayload } from '@/types/sms';

export interface DeliveryQuotePayload {
    provider: string;
    provider_label: string;
    quote_id: string;
    fee: number;
    fee_label: string;
    currency: string;
    eta_min: number;
    eta_max: number;
    eta_label: string;
    expires_at: string;
    distance_km?: number | null;
}

export interface CheckoutTotals {
    subtotal: number;
    subtotal_label: string;
    delivery_fee: number;
    delivery_fee_label: string;
    total: number;
    total_label: string;
}

export interface CheckoutQuoteResponse {
    delivery_method?: 'delivery' | 'pickup';
    quote: DeliveryQuotePayload;
    totals: CheckoutTotals;
}

export type DeliveryMethod = 'delivery' | 'pickup';

export interface PickupDetails {
    name: string;
    phone: string;
    building?: string;
    address: string;
    area?: string;
    city: string;
}

export interface DeliveryOptionsPayload {
    provider: string;
    provider_label: string;
    enabled: boolean;
    live_quotes: boolean;
    pickup: PickupDetails;
    pickup_coordinates: {
        latitude: number | null;
        longitude: number | null;
    };
}

export interface PaymentOptionsPayload {
    online_available: boolean;
    provider: string;
    cod_enabled: boolean;
    cod_instructions: string;
    methods: Array<{
        value: 'mpesa' | 'card' | 'cod';
        label: string;
        description: string;
        enabled?: boolean;
    }>;
}

export interface PurchaseAnalyticsPayload {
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

export interface CheckoutPageProps {
    cart: CartSnapshot;
    defaults: {
        customer_name: string;
        customer_email: string;
        customer_phone: string;
        address_line1: string;
        address_line2: string;
        area: string;
        city: string;
        postal_code: string;
        delivery_notes: string;
        has_saved_address: boolean;
    };
    idempotency_key: string;
    reservation_minutes: number;
    delivery_options: DeliveryOptionsPayload;
    payment_options: PaymentOptionsPayload;
}

export interface OrderAddressPayload {
    name: string;
    phone: string;
    email: string;
    pickup?: boolean;
    store?: PickupDetails | null;
    line1: string;
    line2: string | null;
    area: string | null;
    city: string;
    postal_code: string | null;
    formatted: string;
    notes: string | null;
}

export type PaymentReturnState =
    'verifying' | 'pending' | 'success' | 'failed' | 'review' | null;

export interface OrderPaymentPayload {
    status: string | null;
    status_label: string | null;
    reference: string | null;
    method: string | null;
    method_label?: string;
    provider: string | null;
    provider_label: string | null;
    gateway_response: string | null;
    paid_at_label: string | null;
    amount_label: string;
    refunded_amount_label: string | null;
    refund_reference: string | null;
    payable: boolean;
    pay_url: string | null;
    payments_enabled: boolean;
    return_state: PaymentReturnState;
    message: string;
}

export interface OrderConfirmationPayload {
    order_number: string;
    status: string;
    status_label: string;
    delivery_method: DeliveryMethod;
    is_pickup: boolean;
    payment_method?: string | null;
    payment_method_label?: string;
    is_cod?: boolean;
    placed_at: string | null;
    placed_at_label: string | null;
    customer: {
        name: string;
        email: string;
        phone: string;
    };
    address: OrderAddressPayload;
    notes: string | null;
    items: Array<{
        id: number;
        product_name: string;
        variant_name: string | null;
        sku: string;
        product_url: string | null;
        image: ProductImagePayload | null;
        unit_price: number;
        unit_price_label: string;
        quantity: number;
        line_total: number;
        line_total_label: string;
    }>;
    subtotal: number;
    subtotal_label: string;
    delivery_fee: number;
    delivery_fee_label: string;
    total: number;
    total_label: string;
    currency: string;
    delivery: {
        provider_label: string | null;
        eta_label: string | null;
        quote_expires_at: string | null;
        pickup?: PickupDetails | null;
    };
    stock_reserved_until: string | null;
    stock_reserved_until_label: string | null;
    payment: OrderPaymentPayload;
}

export interface AdminSettingsPayload {
    delivery_provider: string;
    flat_rate_fee: number;
    flat_rate_per_km: number;
    flat_rate_eta_min: number;
    flat_rate_eta_max: number;
    own_driver_fee: number;
    own_driver_per_km: number;
    own_driver_eta_min: number;
    own_driver_eta_max: number;
    pickup_name: string;
    pickup_phone: string;
    pickup_building: string;
    pickup_address: string;
    pickup_area: string;
    pickup_city: string;
    pickup_latitude: number | null;
    pickup_longitude: number | null;
    delivery_enabled: boolean;
    delivery_live_quotes: boolean;
    contact_email: string;
    contact_location: string;
    contact_hours: string;
    contact_whatsapp: string;
    payment_provider: string;
    paystack_public_key: string;
    cod_enabled: boolean;
    cod_instructions: string;
    tracking_lookup: 'email' | 'phone' | 'either';
    sms_provider: string;
    sms_environment: string;
    sms_username: string;
    sms_sender_id: string;
    sms_notify_order_placed: boolean;
    sms_notify_order_status: boolean;
}

export interface AdminSettingsProps {
    settings: AdminSettingsPayload;
    providers: Array<{ value: string; label: string }>;
    uber: {
        provider: string;
        configured: boolean;
        enabled: boolean;
        environment: string;
        client_id: string;
        customer_id: string;
        client_id_source: string | null;
        customer_id_source: string | null;
        client_secret_set: boolean;
        client_secret_hint: string | null;
        client_secret_source: string | null;
    };
    sms: SmsStatusPayload;
    payments: {
        provider: string;
        configured: boolean;
        providers: Array<{ value: string; label: string }>;
        paystack: {
            configured: boolean;
            mode: string;
            public_key: string;
            public_key_set: boolean;
            secret_key_set: boolean;
            secret_key_hint: string | null;
            secret_source: string | null;
            public_source: string | null;
        };
        webhook_url: string;
        webhook_local_url: string;
        public_url_configured: boolean;
        fake_checkout_enabled: boolean;
    };
}
