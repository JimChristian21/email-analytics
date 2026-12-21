<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { BarChart3 } from '@lucide/vue';
import DateRangeFilter from '@/components/analytics/DateRangeFilter.vue';
import EngagementChart from '@/components/analytics/EngagementChart.vue';
import MetricsGrid from '@/components/analytics/MetricsGrid.vue';
import DataPagination from '@/components/DataPagination.vue';
import EmailPerformanceTable from '@/components/emails/EmailPerformanceTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index } from '@/routes/analytics';
import type {
    DailyPoint,
    DateRange,
    Email,
    Metrics,
    Paginated,
    SortState,
} from '@/types';

defineProps<{
    range: DateRange;
    metrics: Metrics;
    daily: DailyPoint[];
    emails: Paginated<Email>;
    sort: SortState;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Analytics', href: index() }] },
});
</script>

<template>
    <Head title="Analytics" />

    <PageHeader
        title="Analytics"
        description="Engagement totals, trends and per-email performance."
    />

    <DateRangeFilter :range="range" />

    <MetricsGrid :metrics="metrics" />

    <Card>
        <CardHeader>
            <CardTitle>Daily activity</CardTitle>
        </CardHeader>
        <CardContent>
            <EngagementChart :data="daily" />
        </CardContent>
    </Card>

    <section class="space-y-4" aria-labelledby="performance-heading">
        <h2 id="performance-heading" class="text-lg font-semibold">
            Email performance
        </h2>
        <EmptyState
            v-if="emails.data.length === 0"
            :icon="BarChart3"
            title="No emails sent in this period"
        />
        <template v-else>
            <EmailPerformanceTable :emails="emails.data" :sort="sort" />
            <DataPagination
                :from="emails.meta.from"
                :to="emails.meta.to"
                :total="emails.meta.total"
                :links="emails.meta.links"
            />
        </template>
    </section>
</template>
