<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import StatusBadge from '@/components/StatusBadge.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime, formatNumber, formatPercent } from '@/lib/format';
import { show } from '@/routes/emails';
import type { Email } from '@/types';

defineProps<{ emails: Email[]; showStatus?: boolean }>();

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
                    <TableHead>Subject</TableHead>
                    <TableHead v-if="showStatus">Status</TableHead>
                    <TableHead class="hidden text-right sm:table-cell"
                        >Recipients</TableHead
                    >
                    <TableHead class="text-right">Sent</TableHead>
                    <TableHead class="text-right">Open rate</TableHead>
                    <TableHead class="text-right">CTR</TableHead>
                    <TableHead class="hidden lg:table-cell">Date</TableHead>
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
