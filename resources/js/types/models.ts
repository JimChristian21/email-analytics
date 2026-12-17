export type Option<T extends string | number = string> = {
    value: T;
    label: string;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

/** Laravel API resource collection with pagination meta. */
export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        per_page: number;
        links: PaginationLink[];
    };
};

/** Plain Laravel LengthAwarePaginator (non-resource). */
export type SimplePaginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    per_page: number;
    links: PaginationLink[];
};

export type ContactStatus = 'subscribed' | 'unsubscribed' | 'suppressed';

export type Document = {
    id: number;
    name: string;
    original_name: string;
    size: number;
    url: string;
    share_url: string;
    created_at: string | null;
    emails_count?: number;
    views_count?: number;
    viewers_count?: number;
    share_opens_count?: number;
    last_share_open_at?: string | null;
};

export type ContactGroup = {
    id: number;
    name: string;
    description?: string | null;
    contacts_count?: number;
};

export type Contact = {
    id: number;
    email: string;
    first_name: string | null;
    last_name: string | null;
    full_name: string;
    company: string | null;
    status: ContactStatus;
    unsubscribed_at: string | null;
    suppressed_at: string | null;
    suppression_reason: string | null;
    groups?: ContactGroup[];
    created_at: string | null;
};

export type ContactOption = {
    id: number;
    email: string;
    full_name: string;
    can_receive: boolean;
};

export type EmailTemplate = {
    id: number;
    name: string;
    subject: string;
    from_name?: string | null;
    from_email?: string | null;
    html_body?: string;
    updated_at: string | null;
};

export type EmailStatus = 'draft' | 'scheduled' | 'sending' | 'sent';

export type RecipientStatus =
    | 'pending'
    | 'sending'
    | 'sent'
    | 'delivered'
    | 'bounced'
    | 'failed'
    | 'suppressed';

export type EmailEventType =
    | 'sent'
    | 'delivered'
    | 'opened'
    | 'clicked'
    | 'bounced'
    | 'complained'
    | 'failed'
    | 'unsubscribed';

export type Metrics = {
    sent: number;
    delivered: number;
    bounced: number;
    failed: number;
    opens: number;
    unique_opens: number;
    clicks: number;
    unique_clicks: number;
    open_rate: number;
    click_rate: number;
    bounce_rate: number;
};

export type DailyPoint = {
    date: string;
    sent: number;
    opens: number;
    clicks: number;
    bounces: number;
};

export type DateRange = { from: string; to: string };

export type DeliveryMode = 'individual' | 'shared';

export type Email = {
    id: number;
    subject: string;
    status: EmailStatus;
    status_label: string;
    delivery_mode: DeliveryMode;
    is_marketing: boolean;
    track_opens: boolean;
    track_clicks: boolean;
    scheduled_at: string | null;
    sent_at: string | null;
    created_at: string | null;
    updated_at: string | null;
    recipients_count?: number;
    accepted_count?: number;
    bounced_count?: number;
    opened_count?: number;
    clicked_count?: number;
    attachments?: Attachment[];
};

export type Attachment = {
    id: number;
    name: string;
    size: number;
    mime_type: string;
};
