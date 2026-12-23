export interface SmsNotificationSettings {
    order_placed: boolean;
    order_status: boolean;
}

export interface SmsStatusPayload {
    provider: string;
    provider_label: string;
    environment: 'sandbox' | 'live';
    username: string;
    sender_id: string;
    configured: boolean;
    api_key_set: boolean;
    api_key_hint: string | null;
    api_key_source: 'settings' | 'env' | null;
    notifications: SmsNotificationSettings;
    providers: Array<{ value: string; label: string }>;
    simulator_url: string;
}

export interface SmsCampaignSummary {
    id: number;
    title: string;
    audience: string;
    audience_label: string;
    segment_label: string | null;
    scheduled_at_label: string | null;
    status: string;
    status_label: string;
    total_recipients: number;
    sent_count: number;
    failed_count: number;
    queued_count: number;
    message_excerpt: string;
    created_at_label: string | null;
    url: string;
}

export interface SmsCampaignPayload extends SmsCampaignSummary {
    message: string;
    completed_at_label: string | null;
}

export interface SmsMessageRow {
    id: number;
    phone: string;
    status: string;
    status_label: string;
    provider_message_id: string | null;
    provider_status: string | null;
    error: string | null;
    sent_at_label: string | null;
}

export interface SmsRecentMessage {
    id: number;
    phone: string;
    message: string;
    kind: string;
    kind_label: string;
    status: string;
    status_label: string;
    error: string | null;
    created_at_label: string | null;
}

export interface SmsTemplateRow {
    id: number;
    name: string;
    body: string;
    destroy_url: string;
}

export interface SmsSegmentOption {
    value: string;
    label: string;
    recipients_count: number;
}

export interface SmsOptOutRow {
    id: number;
    phone: string;
    reason: string | null;
    created_by: string;
    created_at_label: string | null;
    destroy_url: string;
}
