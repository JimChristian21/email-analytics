<script setup lang="ts">
import { computed } from 'vue';
import StatCard from '@/components/analytics/StatCard.vue';
import { formatNumber, formatPercent } from '@/lib/format';
import type { Metrics } from '@/types';

const props = defineProps<{ metrics: Metrics }>();

const cards = computed(() => {
    const m = props.metrics;

    return [
        {
            label: 'Emails sent',
            value: formatNumber(m.sent),
            hint: 'Accepted by your provider',
        },
        {
            label: 'Delivered',
            value: formatNumber(m.delivered),
            hint: 'Confirmed by provider webhook',
        },
        {
            label: 'Opens',
            value: formatNumber(m.opens),
            hint: `${formatNumber(m.unique_opens)} unique`,
        },
        {
            label: 'Open rate',
            value: formatPercent(m.open_rate),
            hint: 'Unique opens ÷ (sent − bounced)',
        },
        {
            label: 'Link clicks',
            value: formatNumber(m.clicks),
            hint: `${formatNumber(m.unique_clicks)} unique`,
        },
        {
            label: 'Click-through rate',
            value: formatPercent(m.click_rate),
            hint: 'Unique clicks ÷ (sent − bounced)',
        },
        {
            label: 'Bounced',
            value: formatNumber(m.bounced),
            hint: `${formatPercent(m.bounce_rate)} bounce rate`,
        },
        {
            label: 'Failed',
            value: formatNumber(m.failed),
            hint: 'Not accepted by the provider',
        },
    ];
});
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
            v-for="card in cards"
            :key="card.label"
            :label="card.label"
            :value="card.value"
            :hint="card.hint"
        />
    </div>
    <p class="text-xs text-muted-foreground">
        Opens are estimates: image blocking and privacy proxies (e.g. Apple
        Mail) mean an open is not proof that someone read the email.
    </p>
</template>
