export interface AddressPayload {
    id: number;
    label: string;
    name: string;
    phone: string;
    address_line1: string;
    address_line2: string | null;
    area: string | null;
    city: string;
    postal_code: string | null;
    delivery_notes: string | null;
    is_default: boolean;
    formatted: string;
    set_default_url: string;
    edit_url: string;
    update_url: string;
    delete_url: string;
}

export interface OrderTimelineEntry {
    id: number;
    from_label: string | null;
    to_status: string;
    to_label: string;
    reason_label: string;
    note: string | null;
    created_at_label: string | null;
}

export interface AccountOrderAddress {
    name?: string;
    phone?: string;
    email?: string;
    line1?: string;
    line2?: string | null;
    area?: string | null;
    city?: string;
    postal_code?: string | null;
    formatted?: string;
    notes?: string | null;
}

export interface AccountOrderDetail {
    order_number: string;
    status: string;
    status_label: string;
    delivery_method: 'delivery' | 'pickup';
    is_pickup: boolean;
    placed_at_label: string | null;
    paid_at_label: string | null;
    dispatched_at_label: string | null;
    delivered_at_label: string | null;
    cancelled_at_label: string | null;
    refunded_at_label: string | null;
    customer: {
        name: string;
        email: string;
        phone: string;
    };
    address: AccountOrderAddress | null;
    notes: string | null;
    fulfilment: {
        courier_name: string | null;
        tracking_reference: string | null;
        delivered_to: string | null;
    };
    items: Array<{
        id: number;
        product_name: string;
        variant_name: string | null;
        sku: string;
        product_url: string | null;
        image: import('@/types/catalogue').ProductImagePayload | null;
        quantity: number;
        unit_price_label: string;
        line_total_label: string;
    }>;
    subtotal_label: string;
    delivery_fee_label: string;
    total_label: string;
    currency: string;
    delivery: {
        provider_label: string | null;
        eta_label: string | null;
        quote_id: string | null;
        fee_label: string;
        pickup: {
            name?: string;
            phone?: string;
            address?: string;
            city?: string;
        } | null;
    };
    payment: {
        status: string | null;
        status_label: string | null;
        reference: string | null;
        method: string | null;
        provider_label: string | null;
        amount_label: string;
        refunded_amount_label: string | null;
        refund_reference: string | null;
        paid_at_label: string | null;
        payable: boolean;
        pay_url: string | null;
        message: string;
    };
    history: OrderTimelineEntry[];
    invoice_url: string;
}
