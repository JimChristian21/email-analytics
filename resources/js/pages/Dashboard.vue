<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Activity, Plus } from '@lucide/vue';
import DateRangeFilter from '@/components/analytics/DateRangeFilter.vue';
import EngagementChart from '@/components/analytics/EngagementChart.vue';
import MetricsGrid from '@/components/analytics/MetricsGrid.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime } from '@/lib/format';
import { dashboard } from '@/routes';
import { create } from '@/routes/emails';
import { show as showRecipient } from '@/routes/emails/recipients';
import type { DailyPoint, DateRange, EmailEventType, Metrics } from '@/types';

type ActivityItem = {
    id: number;
    type: EmailEventType;
    label: string;
    occurred_at: string;
    recipient: string;
    recipient_id: number;
    email_id: number;
    subject: string;
};

defineProps<{
    range: DateRange;
    metrics: Metrics;
    daily: DailyPoint[];
    activity: ActivityItem[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});
</script>

<template>
    <Head title="Dashboard" />

    <PageHeader
        title="Dashboard"
        description="Email performance for the selected period."
    >
        <Button as-child>
            <Link :href="create()"><Plus /> Compose</Link>
        </Button>
    </PageHeader>

    <DateRangeFilter :range="range" />

    <MetricsGrid :metrics="metrics" />

    <div class="grid gap-4 xl:grid-cols-3">
        <Card class="xl:col-span-2">
            <CardHeader>
                <CardTitle>Daily activity</CardTitle>
            </CardHeader>
            <CardContent>
                <EngagementChart :data="daily" />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Recent activity</CardTitle>
            </CardHeader>
            <CardContent>
                <EmptyState
                    v-if="activity.length === 0"
                    :icon="Activity"
                    title="No activity yet"
                    description="Sends, opens, clicks and bounces will appear here."
                />
                <ol v-else class="space-y-3">
                    <li
                        v-for="item in activity"
                        :key="item.id"
                        class="flex items-start justify-between gap-3 text-sm"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="
                                    showRecipient({
                                        email: item.email_id,
                                        recipient: item.recipient_id,
                                    })
                                "
                                class="block truncate font-medium hover:underline"
                            >
                                {{ item.recipient }}
                            </Link>
                            <p class="truncate text-muted-foreground">
                                {{ item.subject }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatDateTime(item.occurred_at) }}
                            </p>
                        </div>
                        <StatusBadge :status="item.type" :label="item.label" />
                    </li>
                </ol>
            </CardContent>
        </Card>
    </div>
</template>
