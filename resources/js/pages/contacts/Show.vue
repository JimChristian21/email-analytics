<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Mail, Pencil, Trash2 } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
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
import { useSort } from '@/composables/useSort';
import { formatDateTime } from '@/lib/format';
import { destroy, edit, index, subscription } from '@/routes/contacts';
import { show as showEmail } from '@/routes/emails';
import type {
    Contact,
    RecipientStatus,
    SimplePaginated,
    SortState,
} from '@/types';

type HistoryItem = {
    id: number;
    email_id: number;
    subject: string;
    status: RecipientStatus;
    status_label: string;
    opens_count: number;
    clicks_count: number;
    sent_at: string | null;
};

const props = defineProps<{
    contact: Contact;
    history: SimplePaginated<HistoryItem>;
    sort: SortState;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Contacts', href: index() }] },
});

const { confirm } = useConfirm();
const { direction, toggle } = useSort(() => props.sort, {
    descFirst: ['opens', 'clicks', 'sent'],
    only: ['history', 'sort'],
});

type SubscriptionAction =
    | 'unsubscribe'
    | 'resubscribe'
    | 'suppress'
    | 'unsuppress';

function setSubscription(action: SubscriptionAction): void {
    router.visit(subscription(props.contact), {
        data: { action },
        preserveScroll: true,
    });
}

async function remove(): Promise<void> {
    const confirmed = await confirm({
        title: `Delete ${props.contact.email}?`,
        description: 'Sending history is kept for analytics.',
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(destroy(props.contact));
    }
}
</script>

<template>
    <Head :title="contact.full_name || contact.email" />

    <PageHeader
        :title="contact.full_name || contact.email"
        :description="contact.full_name ? contact.email : undefined"
    >
        <Button variant="outline" as-child>
            <Link :href="edit(contact)"><Pencil /> Edit</Link>
        </Button>
        <Button variant="outline" @click="remove"><Trash2 /> Delete</Button>
    </PageHeader>

    <div class="grid gap-4 lg:grid-cols-3">
        <Card>
            <CardHeader>
                <CardTitle>Details</CardTitle>
            </CardHeader>
            <CardContent>
                <dl class="grid gap-3 text-sm">
                    <div>
                        <dt class="text-muted-foreground">Company</dt>
                        <dd>{{ contact.company ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Groups</dt>
                        <dd class="mt-1 flex flex-wrap gap-1">
                            <Badge
                                v-for="group in contact.groups"
                                :key="group.id"
                                variant="secondary"
                            >
                                {{ group.name }}
                            </Badge>
                            <span v-if="!contact.groups?.length">—</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Added</dt>
                        <dd>{{ formatDateTime(contact.created_at) }}</dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <Card class="lg:col-span-2">
            <CardHeader>
                <CardTitle class="flex items-center gap-2">
                    Subscription
                    <StatusBadge :status="contact.status" />
                </CardTitle>
                <CardDescription>
                    Unsubscribed and suppressed contacts are skipped
                    automatically when sending.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4 text-sm">
                <p v-if="contact.unsubscribed_at">
                    Unsubscribed on
                    {{ formatDateTime(contact.unsubscribed_at) }}.
                </p>
                <p v-if="contact.suppressed_at">
                    Suppressed on
                    {{ formatDateTime(contact.suppressed_at) }} ({{
                        contact.suppression_reason
                    }}).
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="contact.unsubscribed_at"
                        variant="outline"
                        size="sm"
                        @click="setSubscription('resubscribe')"
                    >
                        Resubscribe
                    </Button>
                    <Button
                        v-else
                        variant="outline"
                        size="sm"
                        @click="setSubscription('unsubscribe')"
                    >
                        Mark as unsubscribed
                    </Button>
                    <Button
                        v-if="contact.suppressed_at"
                        variant="outline"
                        size="sm"
                        @click="setSubscription('unsuppress')"
                    >
                        Remove suppression
                    </Button>
                    <Button
                        v-else
                        variant="outline"
                        size="sm"
                        @click="setSubscription('suppress')"
                    >
                        Suppress
                    </Button>
                </div>
            </CardContent>
        </Card>
    </div>

    <section class="space-y-4" aria-labelledby="history-heading">
        <h2 id="history-heading" class="text-lg font-semibold">
            Email history
        </h2>

        <EmptyState
            v-if="history.data.length === 0"
            :icon="Mail"
            title="No emails sent to this contact yet"
        />

        <div v-else class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <SortableHead
                            label="Subject"
                            :direction="direction('subject')"
                            @toggle="toggle('subject')"
                        />
                        <SortableHead
                            label="Status"
                            :direction="direction('status')"
                            @toggle="toggle('status')"
                        />
                        <SortableHead
                            label="Opens"
                            align="right"
                            class="text-right"
                            :direction="direction('opens')"
                            @toggle="toggle('opens')"
                        />
                        <SortableHead
                            label="Clicks"
                            align="right"
                            class="text-right"
                            :direction="direction('clicks')"
                            @toggle="toggle('clicks')"
                        />
                        <SortableHead
                            label="Sent"
                            class="hidden md:table-cell"
                            :direction="direction('sent')"
                            @toggle="toggle('sent')"
                        />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="item in history.data" :key="item.id">
                        <TableCell>
                            <Link
                                :href="showEmail(item.email_id)"
                                class="font-medium hover:underline"
                            >
                                {{ item.subject }}
                            </Link>
                        </TableCell>
                        <TableCell>
                            <StatusBadge
                                :status="item.status"
                                :label="item.status_label"
                            />
                        </TableCell>
                        <TableCell class="text-right">{{
                            item.opens_count
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            item.clicks_count
                        }}</TableCell>
                        <TableCell class="hidden md:table-cell">
                            {{ formatDateTime(item.sent_at) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <DataPagination
            :from="history.from"
            :to="history.to"
            :total="history.total"
            :links="history.links"
        />
    </section>
</template>
