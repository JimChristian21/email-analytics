<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

const props = defineProps<{
    status: string;
    label?: string;
}>();

const tone: Record<string, string> = {
    // Neutral / in progress
    draft: 'bg-muted text-muted-foreground',
    pending: 'bg-muted text-muted-foreground',
    sending: 'bg-blue-500/15 text-blue-700 dark:text-blue-300',
    scheduled: 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
    // Positive
    sent: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    delivered: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    subscribed: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    opened: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    clicked: 'bg-teal-500/15 text-teal-700 dark:text-teal-300',
    // Negative
    bounced: 'bg-red-500/15 text-red-700 dark:text-red-300',
    failed: 'bg-red-500/15 text-red-700 dark:text-red-300',
    complained: 'bg-red-500/15 text-red-700 dark:text-red-300',
    suppressed: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    unsubscribed: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
};

const text = computed(
    () =>
        props.label ??
        props.status.charAt(0).toUpperCase() + props.status.slice(1),
);
</script>

<template>
    <Badge
        variant="outline"
        :class="cn('border-transparent', tone[status] ?? 'bg-muted')"
    >
        {{ text }}
    </Badge>
</template>
