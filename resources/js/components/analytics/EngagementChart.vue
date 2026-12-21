<script setup lang="ts">
import { VisAxis, VisLine, VisXYContainer } from '@unovis/vue';
import { computed, ref } from 'vue';
import SortableHead from '@/components/SortableHead.vue';
import { Button } from '@/components/ui/button';
import type { ChartConfig } from '@/components/ui/chart';
import {
    ChartContainer,
    ChartCrosshair,
    ChartTooltip,
    ChartTooltipContent,
    componentToString,
} from '@/components/ui/chart';
import {
    Table,
    TableBody,
    TableCell,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useLocalSort } from '@/composables/useSort';
import { formatDate, formatNumber } from '@/lib/format';
import type { DailyPoint } from '@/types';

const props = defineProps<{ data: DailyPoint[] }>();

type SeriesKey = 'sent' | 'opens' | 'clicks';

// One count axis for all three series (same unit), fixed colour order.
const config = {
    sent: { label: 'Sent', color: 'var(--chart-1)' },
    opens: { label: 'Opens', color: 'var(--chart-2)' },
    clicks: { label: 'Clicks', color: 'var(--chart-3)' },
} satisfies ChartConfig;

const keys: SeriesKey[] = ['sent', 'opens', 'clicks'];
const showTable = ref(false);

// All days are on the page, so the table sorts them here.
const {
    sorted: rows,
    direction,
    toggle,
} = useLocalSort(
    () => props.data,
    {
        date: (point) => point.date,
        sent: (point) => point.sent,
        opens: (point) => point.opens,
        clicks: (point) => point.clicks,
        bounces: (point) => point.bounces,
    },
    { descFirst: ['sent', 'opens', 'clicks', 'bounces'] },
);

const points = computed(() =>
    props.data.map((point) => ({
        date: new Date(`${point.date}T00:00:00`),
        sent: point.sent,
        opens: point.opens,
        clicks: point.clicks,
    })),
);

type Point = (typeof points.value)[number];

const isEmpty = computed(() =>
    props.data.every((p) => p.sent === 0 && p.opens === 0 && p.clicks === 0),
);

const x = (d: Point) => d.date.getTime();
const y = keys.map((key) => (d: Point) => d[key]);
const colors = keys.map((key) => config[key].color);

const tickFormat = (value: number | Date) =>
    new Date(value).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

const tooltip = componentToString(config, ChartTooltipContent, {
    labelFormatter: (value: number | Date) =>
        formatDate(new Date(value).toISOString()),
});
</script>

<template>
    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <ul class="flex flex-wrap gap-4 text-sm" aria-label="Legend">
                <li
                    v-for="key in keys"
                    :key="key"
                    class="flex items-center gap-1.5"
                >
                    <span
                        class="size-2.5 rounded-xs"
                        :style="{ background: config[key].color }"
                        aria-hidden="true"
                    />
                    {{ config[key].label }}
                </li>
            </ul>
            <Button
                variant="ghost"
                size="sm"
                :aria-pressed="showTable"
                @click="showTable = !showTable"
            >
                {{ showTable ? 'View chart' : 'View as table' }}
            </Button>
        </div>

        <p
            v-if="isEmpty"
            class="flex h-64 items-center justify-center rounded-md border border-dashed text-sm text-muted-foreground"
        >
            No activity in this period.
        </p>

        <ChartContainer
            v-else-if="!showTable"
            :config="config"
            class="aspect-auto h-64"
            cursor
            role="img"
            aria-label="Daily emails sent, opens and clicks"
        >
            <VisXYContainer :data="points" :margin="{ left: 8, right: 8 }">
                <VisLine :x="x" :y="y" :color="colors" :line-width="2" />
                <VisAxis
                    type="x"
                    :x="x"
                    :tick-line="false"
                    :domain-line="false"
                    :grid-line="false"
                    :num-ticks="6"
                    :tick-format="tickFormat"
                />
                <VisAxis
                    type="y"
                    :num-ticks="4"
                    :tick-line="false"
                    :domain-line="false"
                    :tick-format="(v: number) => formatNumber(v)"
                />
                <ChartTooltip />
                <ChartCrosshair :template="tooltip" :color="colors" />
            </VisXYContainer>
        </ChartContainer>

        <div v-else class="max-h-64 overflow-auto rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <SortableHead
                            label="Date"
                            :direction="direction('date')"
                            @toggle="toggle('date')"
                        />
                        <SortableHead
                            label="Sent"
                            align="right"
                            class="text-right"
                            :direction="direction('sent')"
                            @toggle="toggle('sent')"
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
                            label="Bounces"
                            align="right"
                            class="text-right"
                            :direction="direction('bounces')"
                            @toggle="toggle('bounces')"
                        />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="point in rows" :key="point.date">
                        <TableCell>{{
                            formatDate(`${point.date}T00:00:00`)
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            point.sent
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            point.opens
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            point.clicks
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            point.bounces
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
