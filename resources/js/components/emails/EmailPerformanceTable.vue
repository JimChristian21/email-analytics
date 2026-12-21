<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import SortableHead from '@/components/SortableHead.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useSort } from '@/composables/useSort';
import { formatDateTime, formatNumber, formatPercent } from '@/lib/format';
import { show } from '@/routes/emails';
import type { Email, SortState } from '@/types';

const props = defineProps<{
    emails: Email[];
    sort: SortState;
    showStatus?: boolean;
}>();

const { direction, toggle } = useSort(() => props.sort, {
    descFirst: ['recipients', 'sent', 'open_rate', 'ctr', 'date'],
});

function reached(email: Email): number {
    return Math.max(
        (email.accepted_count ?? 0) - (email.bounced_count ?? 0),
        0,
    );
}

function rate(part: number | undefined, email: Email): string {
    const whole = reached(email);

    return whole > 0 ? formatPercent((part ?? 0) / whole) : '—';
}
</script>

<template>
    <div class="rounded-md border">
        <Table>
            <TableHeader>
                <TableRow>
                    <SortableHead
                        label="Subject"
                        :direction="direction('subject')"
                        @toggle="toggle('subject')"
                    />
                    <SortableHead
                        v-if="showStatus"
                        label="Status"
                        :direction="direction('status')"
                        @toggle="toggle('status')"
                    />
                    <SortableHead
                        label="Recipients"
                        align="right"
                        class="hidden text-right sm:table-cell"
                        :direction="direction('recipients')"
                        @toggle="toggle('recipients')"
                    />
                    <SortableHead
                        label="Sent"
                        align="right"
                        class="text-right"
                        :direction="direction('sent')"
                        @toggle="toggle('sent')"
                    />
                    <SortableHead
                        label="Open rate"
                        align="right"
                        class="text-right"
                        :direction="direction('open_rate')"
                        @toggle="toggle('open_rate')"
                    />
                    <SortableHead
                        label="CTR"
                        align="right"
                        class="text-right"
                        :direction="direction('ctr')"
                        @toggle="toggle('ctr')"
                    />
                    <SortableHead
                        label="Date"
                        class="hidden lg:table-cell"
                        :direction="direction('date')"
                        @toggle="toggle('date')"
                    />
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="email in emails" :key="email.id">
                    <TableCell class="max-w-72">
                        <Link
                            :href="show(email)"
                            class="block truncate font-medium hover:underline"
                        >
                            {{ email.subject }}
                        </Link>
                    </TableCell>
                    <TableCell v-if="showStatus">
                        <StatusBadge
                            :status="email.status"
                            :label="email.status_label"
                        />
                    </TableCell>
                    <TableCell
                        class="hidden text-right tabular-nums sm:table-cell"
                    >
                        {{ formatNumber(email.recipients_count ?? 0) }}
                    </TableCell>
                    <TableCell class="text-right tabular-nums">
                        {{ formatNumber(email.accepted_count ?? 0) }}
                    </TableCell>
                    <TableCell class="text-right tabular-nums">
                        {{ rate(email.opened_count, email) }}
                    </TableCell>
                    <TableCell class="text-right tabular-nums">
                        {{ rate(email.clicked_count, email) }}
                    </TableCell>
                    <TableCell class="hidden lg:table-cell">
                        {{
                            formatDateTime(
                                email.sent_at ??
                                    email.scheduled_at ??
                                    email.updated_at,
                            )
                        }}
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>
</template>
