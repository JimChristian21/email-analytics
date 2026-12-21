<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarX,
    FileText,
    Paperclip,
    Pencil,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import MetricsGrid from '@/components/analytics/MetricsGrid.vue';
import DataPagination from '@/components/DataPagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchInput from '@/components/SearchInput.vue';
import SortableHead from '@/components/SortableHead.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useConfirm } from '@/composables/useConfirm';
import { useFilters } from '@/composables/useFilters';
import { useSort } from '@/composables/useSort';
import { formatBytes, formatDateTime, formatNumber } from '@/lib/format';
import { cancel, destroy, edit, index } from '@/routes/emails';
import { show as downloadAttachment } from '@/routes/emails/attachments';
import { show as showRecipient } from '@/routes/emails/recipients';
import type {
    Email,
    Metrics,
    Option,
    RecipientStatus,
    SimplePaginated,
    SortState,
} from '@/types';

type RecipientRow = {
    id: number;
    email: string;
    name: string | null;
    status: RecipientStatus;
    status_label: string;
    role: string;
    opens_count: number;
    clicks_count: number;
    link_clicks_count: number;
    files_count: number;
    sent_at: string | null;
    error: string | null;
};

const props = defineProps<{
    email: Email;
    templateName: string | null;
    sender: { name: string | null; email: string };
    /** Keyed by header field: to, and cc/bcc when used. */
    audience: Record<string, { contacts: number; groups: string[] }>;
    metrics: Metrics;
    /** Shared emails only: engagement of the one copy everyone received. */
    sharedEngagement: {
        opens: number;
        clicks: number;
        last_activity_at: string | null;
        links: { url: string; document: string | null; clicks: number }[];
    } | null;
    statusCounts: Record<string, number>;
    recipients: SimplePaginated<RecipientRow>;
    attachmentDownloads: Record<
        number,
        { downloads: number; recipients: number }
    >;
    documentViews: { name: string; views: number; recipients: number }[];
    filters: { search: string | null; status: string | null };
    sort: SortState;
    recipientStatuses: Option[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Emails', href: index() }] },
});

const { confirm } = useConfirm();
const { filters } = useFilters(
    { ...props.filters },
    { only: ['recipients', 'filters', 'sort'] },
);
const { direction, toggle } = useSort(() => props.sort, {
    descFirst: ['opens', 'link_clicks', 'files', 'sent'],
    only: ['recipients', 'sort'],
});

const editable = computed(() =>
    ['draft', 'scheduled'].includes(props.email.status),
);
const dispatched = computed(() =>
    ['sending', 'sent'].includes(props.email.status),
);
const shared = computed(() => props.email.delivery_mode === 'shared');

function viewSummary(stats: { views: number; recipients: number }): string {
    if (stats.views === 0) {
        return 'Not opened yet';
    }

    const views = `${formatNumber(stats.views)} view${stats.views === 1 ? '' : 's'}`;
    const recipients = `${formatNumber(stats.recipients)} recipient${stats.recipients === 1 ? '' : 's'}`;

    return `${views} · ${recipients}`;
}

function downloadSummary(attachmentId: number): string {
    const stats = props.attachmentDownloads[attachmentId];

    if (!stats || stats.downloads === 0) {
        return 'Not downloaded yet';
    }

    const downloads = `${formatNumber(stats.downloads)} download${stats.downloads === 1 ? '' : 's'}`;
    const recipients = `${formatNumber(stats.recipients)} recipient${stats.recipients === 1 ? '' : 's'}`;

    return `${downloads} · ${recipients}`;
}

async function remove(): Promise<void> {
    const confirmed = await confirm({
        title: 'Delete this email?',
        description: dispatched.value
            ? 'Its recipients, events and statistics will be deleted too.'
            : 'This cannot be undone.',
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(destroy(props.email));
    }
}

async function cancelSchedule(): Promise<void> {
    const confirmed = await confirm({
        title: 'Cancel the schedule?',
        description: 'The email becomes a draft again.',
        confirmText: 'Cancel schedule',
    });

    if (confirmed) {
        router.visit(cancel(props.email), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="email.subject" />

    <PageHeader :title="email.subject">
        <Button
            v-if="email.status === 'scheduled'"
            variant="outline"
            @click="cancelSchedule"
        >
            <CalendarX /> Cancel schedule
        </Button>
        <Button v-if="editable" variant="outline" as-child>
            <Link :href="edit(email)"><Pencil /> Edit</Link>
        </Button>
        <Button
            v-if="email.status !== 'sending'"
            variant="outline"
            @click="remove"
        >
            <Trash2 /> Delete
        </Button>
    </PageHeader>

    <div
        class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
    >
        <StatusBadge :status="email.status" :label="email.status_label" />
        <span v-if="email.status === 'scheduled'"
            >for {{ formatDateTime(email.scheduled_at) }}</span
        >
        <span v-if="email.sent_at"
            >· dispatched {{ formatDateTime(email.sent_at) }}</span
        >
        <span v-if="templateName">· template “{{ templateName }}”</span>
        <span
            >· from
            <template v-if="sender.name">{{ sender.name }} &lt;</template
            >{{ sender.email
            }}<template v-if="sender.name">&gt;</template></span
        >
        <Badge variant="outline">{{
            email.track_opens ? 'Opens tracked' : 'Opens not tracked'
        }}</Badge>
        <Badge variant="outline">{{
            email.track_clicks ? 'Clicks tracked' : 'Clicks not tracked'
        }}</Badge>
        <Badge v-if="email.is_marketing" variant="outline">Marketing</Badge>
        <Badge v-if="shared" variant="outline"
            >Shared: recipients see each other</Badge
        >
    </div>

    <template v-if="dispatched">
        <Card v-if="sharedEngagement">
            <CardHeader>
                <CardTitle>Engagement (all recipients together)</CardTitle>
                <CardDescription>
                    Everyone received the same copy, so opens and clicks are
                    totals for the email, not per person. Opens are approximate:
                    some mail apps load images automatically.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <p
                    v-if="!email.track_opens && !email.track_clicks"
                    class="text-sm text-muted-foreground"
                >
                    This email was sent without tracking.
                </p>
                <dl v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                    <div>
                        <dt class="text-sm text-muted-foreground">Opens</dt>
                        <dd class="text-2xl font-semibold tabular-nums">
                            {{
                                email.track_opens
                                    ? formatNumber(sharedEngagement.opens)
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-muted-foreground">Clicks</dt>
                        <dd class="text-2xl font-semibold tabular-nums">
                            {{
                                email.track_clicks
                                    ? formatNumber(sharedEngagement.clicks)
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-muted-foreground">
                            Last activity
                        </dt>
                        <dd class="text-sm">
                            {{
                                sharedEngagement.last_activity_at
                                    ? formatDateTime(
                                          sharedEngagement.last_activity_at,
                                      )
                                    : 'None yet'
                            }}
                        </dd>
                    </div>
                </dl>
                <ul
                    v-if="email.track_clicks && sharedEngagement.links.length"
                    class="divide-y rounded-md border text-sm"
                    aria-label="Clicks per link"
                >
                    <li
                        v-for="link in sharedEngagement.links"
                        :key="link.url"
                        class="flex items-center gap-3 px-3 py-2"
                    >
                        <FileText
                            v-if="link.document"
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 truncate">
                            {{ link.document ?? link.url }}
                        </span>
                        <span
                            class="ml-auto shrink-0 text-muted-foreground tabular-nums"
                        >
                            {{ formatNumber(link.clicks) }} click{{
                                link.clicks === 1 ? '' : 's'
                            }}
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>
        <MetricsGrid v-else :metrics="metrics" />

        <div
            class="flex flex-wrap gap-2 text-sm"
            aria-label="Recipients by status"
        >
            <span
                v-for="(count, status) in statusCounts"
                :key="status"
                class="flex items-center gap-1"
            >
                <StatusBadge :status="String(status)" />
                {{ formatNumber(count) }}
            </span>
        </div>
    </template>

    <div class="grid gap-4 lg:grid-cols-2">
        <Card>
            <CardHeader>
                <CardTitle>Audience</CardTitle>
            </CardHeader>
            <CardContent class="space-y-3 text-sm">
                <div v-for="(field, role) in audience" :key="role">
                    <p v-if="shared" class="font-medium uppercase">
                        {{ role }}
                    </p>
                    <p>{{ field.contacts }} individually selected contact(s)</p>
                    <p v-if="field.groups.length">
                        Groups: {{ field.groups.join(', ') }}
                    </p>
                </div>
            </CardContent>
        </Card>
        <Card>
            <CardHeader>
                <CardTitle>Attachments</CardTitle>
            </CardHeader>
            <CardContent>
                <p
                    v-if="!email.attachments?.length"
                    class="text-sm text-muted-foreground"
                >
                    None
                </p>
                <ul v-else class="space-y-1 text-sm">
                    <li
                        v-for="file in email.attachments"
                        :key="file.id"
                        class="flex items-center gap-2"
                    >
                        <Paperclip class="size-4" aria-hidden="true" />
                        <a
                            :href="
                                downloadAttachment.url({
                                    email: email.id,
                                    attachment: file.id,
                                })
                            "
                            class="hover:underline"
                        >
                            {{ file.name }}
                        </a>
                        <span class="text-muted-foreground">{{
                            formatBytes(file.size)
                        }}</span>
                        <span
                            v-if="dispatched && email.track_clicks"
                            class="ml-auto text-muted-foreground tabular-nums"
                        >
                            {{ downloadSummary(file.id) }}
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>
        <Card v-if="documentViews.length">
            <CardHeader>
                <CardTitle>Linked documents</CardTitle>
            </CardHeader>
            <CardContent>
                <ul class="space-y-1 text-sm">
                    <li
                        v-for="doc in documentViews"
                        :key="doc.name"
                        class="flex items-center gap-2"
                    >
                        <FileText class="size-4" aria-hidden="true" />
                        <span>{{ doc.name }}</span>
                        <span
                            class="ml-auto text-muted-foreground tabular-nums"
                        >
                            {{ viewSummary(doc) }}
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>

    <section
        v-if="dispatched"
        class="space-y-4"
        aria-labelledby="recipients-heading"
    >
        <h2 id="recipients-heading" class="text-lg font-semibold">
            Recipients
        </h2>

        <div class="flex flex-col gap-2 sm:flex-row">
            <SearchInput
                v-model="filters.search"
                placeholder="Search recipients"
            />
            <NativeSelect
                v-model="filters.status"
                class="sm:w-48"
                placeholder="All statuses"
                :options="recipientStatuses"
                aria-label="Filter recipients by status"
            />
        </div>

        <EmptyState
            v-if="recipients.data.length === 0"
            :icon="Users"
            title="No recipients match"
        />

        <div v-else class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <SortableHead
                            label="Recipient"
                            :direction="direction('recipient')"
                            @toggle="toggle('recipient')"
                        />
                        <SortableHead
                            v-if="shared"
                            label="Field"
                            :direction="direction('role')"
                            @toggle="toggle('role')"
                        />
                        <SortableHead
                            label="Status"
                            :direction="direction('status')"
                            @toggle="toggle('status')"
                        />
                        <template v-if="!shared">
                            <SortableHead
                                label="Opens"
                                align="right"
                                class="text-right"
                                :direction="direction('opens')"
                                @toggle="toggle('opens')"
                            />
                            <SortableHead
                                label="Link clicks"
                                align="right"
                                class="text-right"
                                :direction="direction('link_clicks')"
                                @toggle="toggle('link_clicks')"
                            />
                            <SortableHead
                                label="Files opened"
                                align="right"
                                class="text-right"
                                :direction="direction('files')"
                                @toggle="toggle('files')"
                            />
                        </template>
                        <SortableHead
                            label="Sent"
                            class="hidden md:table-cell"
                            :direction="direction('sent')"
                            @toggle="toggle('sent')"
                        />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="recipient in recipients.data"
                        :key="recipient.id"
                    >
                        <TableCell>
                            <Link
                                :href="
                                    showRecipient({
                                        email: email.id,
                                        recipient: recipient.id,
                                    })
                                "
                                class="font-medium hover:underline"
                            >
                                {{ recipient.email }}
                            </Link>
                            <p
                                v-if="recipient.error"
                                class="max-w-md truncate text-xs text-destructive"
                            >
                                {{ recipient.error }}
                            </p>
                        </TableCell>
                        <TableCell v-if="shared">
                            <Badge variant="outline">{{
                                recipient.role
                            }}</Badge>
                        </TableCell>
                        <TableCell>
                            <StatusBadge
                                :status="recipient.status"
                                :label="recipient.status_label"
                            />
                        </TableCell>
                        <template v-if="!shared">
                            <TableCell class="text-right tabular-nums">{{
                                recipient.opens_count
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                recipient.link_clicks_count
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                recipient.files_count
                            }}</TableCell>
                        </template>
                        <TableCell class="hidden md:table-cell">{{
                            formatDateTime(recipient.sent_at)
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <DataPagination
            :from="recipients.from"
            :to="recipients.to"
            :total="recipients.total"
            :links="recipients.links"
        />
    </section>
</template>
