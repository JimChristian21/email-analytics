<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { History } from '@lucide/vue';
import EmailPreview from '@/components/EmailPreview.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDateTime } from '@/lib/format';
import { show as showContact } from '@/routes/contacts';
import { index, show as showEmail } from '@/routes/emails';
import { content } from '@/routes/emails/recipients';
import type { EmailEventType, RecipientStatus } from '@/types';

type TimelineEvent = {
    id: number;
    type: EmailEventType;
    label: string;
    occurred_at: string;
    url: string | null;
    attachment: string | null;
    user_agent: string | null;
    provider: string | null;
    details: Record<string, unknown> | null;
};

const props = defineProps<{
    email: { id: number; subject: string };
    recipient: {
        id: number;
        contact_id: number | null;
        email: string;
        name: string | null;
        status: RecipientStatus;
        status_label: string;
        rendered_subject: string | null;
        has_content: boolean;
        provider_message_id: string | null;
        error: string | null;
        opens_count: number;
        clicks_count: number;
        sent_at: string | null;
        delivered_at: string | null;
        bounced_at: string | null;
        failed_at: string | null;
        first_opened_at: string | null;
        first_clicked_at: string | null;
    };
    events: TimelineEvent[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Emails', href: index() }] },
});

const facts: { label: string; value: () => string }[] = [
    {
        label: 'Sent (accepted)',
        value: () => formatDateTime(props.recipient.sent_at),
    },
    {
        label: 'Delivered',
        value: () => formatDateTime(props.recipient.delivered_at),
    },
    {
        label: 'Bounced',
        value: () => formatDateTime(props.recipient.bounced_at),
    },
    { label: 'Failed', value: () => formatDateTime(props.recipient.failed_at) },
    {
        label: 'First opened',
        value: () => formatDateTime(props.recipient.first_opened_at),
    },
    {
        label: 'First clicked',
        value: () => formatDateTime(props.recipient.first_clicked_at),
    },
    {
        label: 'Opens / clicks',
        value: () =>
            `${props.recipient.opens_count} / ${props.recipient.clicks_count}`,
    },
    {
        label: 'Provider message ID',
        value: () => props.recipient.provider_message_id ?? '—',
    },
];
</script>

<template>
    <Head :title="recipient.email" />

    <PageHeader
        :title="
            recipient.name
                ? `${recipient.name} <${recipient.email}>`
                : recipient.email
        "
    >
        <StatusBadge
            :status="recipient.status"
            :label="recipient.status_label"
        />
    </PageHeader>

    <p class="text-sm text-muted-foreground">
        Email:
        <Link :href="showEmail(email.id)" class="hover:underline">{{
            email.subject
        }}</Link>
        <template v-if="recipient.contact_id">
            ·
            <Link
                :href="showContact(recipient.contact_id)"
                class="hover:underline"
                >View contact</Link
            >
        </template>
    </p>

    <p
        v-if="recipient.error"
        class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
    >
        {{ recipient.error }}
    </p>

    <div class="grid gap-4 lg:grid-cols-3">
        <Card>
            <CardHeader>
                <CardTitle>Delivery</CardTitle>
                <CardDescription>
                    “Delivered” is only set when the provider confirms it.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <dl class="grid gap-2 text-sm">
                    <div
                        v-for="fact in facts"
                        :key="fact.label"
                        class="flex justify-between gap-4"
                    >
                        <dt class="text-muted-foreground">{{ fact.label }}</dt>
                        <dd class="truncate text-right">{{ fact.value() }}</dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <Card class="lg:col-span-2">
            <CardHeader>
                <CardTitle>Activity timeline</CardTitle>
            </CardHeader>
            <CardContent>
                <EmptyState
                    v-if="events.length === 0"
                    :icon="History"
                    title="No activity recorded"
                />
                <ol v-else class="relative space-y-4 border-l pl-6">
                    <li
                        v-for="event in events"
                        :key="event.id"
                        class="relative"
                    >
                        <span
                            class="absolute top-1.5 -left-[29px] size-2.5 rounded-full border-2 border-background bg-foreground"
                            aria-hidden="true"
                        />
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusBadge
                                :status="event.type"
                                :label="event.label"
                            />
                            <time
                                :datetime="event.occurred_at"
                                class="text-sm text-muted-foreground"
                            >
                                {{ formatDateTime(event.occurred_at) }}
                            </time>
                            <span
                                v-if="event.provider"
                                class="text-xs text-muted-foreground"
                                >via {{ event.provider }}</span
                            >
                        </div>
                        <p v-if="event.url" class="mt-1 truncate text-sm">
                            {{ event.url }}
                        </p>
                        <p
                            v-if="event.attachment"
                            class="mt-1 truncate text-sm"
                        >
                            {{ event.attachment }}
                        </p>
                        <p
                            v-if="event.user_agent"
                            class="mt-1 truncate text-xs text-muted-foreground"
                        >
                            {{ event.user_agent }}
                        </p>
                        <pre
                            v-if="event.details"
                            class="mt-1 overflow-x-auto rounded bg-muted p-2 text-xs"
                            >{{ JSON.stringify(event.details, null, 2) }}</pre>
                    </li>
                </ol>
            </CardContent>
        </Card>
    </div>

    <Card v-if="recipient.has_content">
        <CardHeader>
            <CardTitle>Sent content</CardTitle>
            <CardDescription>
                Subject: {{ recipient.rendered_subject }} — exactly as
                personalised at send time (tracking removed, so viewing it
                doesn't count as an open).
            </CardDescription>
        </CardHeader>
        <CardContent>
            <EmailPreview
                title="Sent email content"
                :src="content.url({ email: email.id, recipient: recipient.id })"
            />
        </CardContent>
    </Card>
</template>
