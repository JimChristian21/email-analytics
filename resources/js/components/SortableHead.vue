<script setup lang="ts">
import { ArrowDown, ArrowUp, ArrowUpDown } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { TableHead } from '@/components/ui/table';
import { cn } from '@/lib/utils';
import type { SortDirection } from '@/types';

const props = defineProps<{
    label: string;
    direction: SortDirection | null;
    align?: 'left' | 'right';
    class?: HTMLAttributes['class'];
}>();

const emit = defineEmits<{ toggle: [] }>();

const ariaSort = computed(() =>
    props.direction === 'asc'
        ? 'ascending'
        : props.direction === 'desc'
          ? 'descending'
          : 'none',
);
</script>

<template>
    <TableHead :class="props.class" :aria-sort="ariaSort">
        <button
            type="button"
            :class="
                cn(
                    'inline-flex items-center gap-1 rounded-sm px-2 py-1 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                    align === 'right' ? '-mr-2 flex-row-reverse' : '-ml-2',
                )
            "
            @click="emit('toggle')"
        >
            {{ label }}
            <ArrowUp
                v-if="direction === 'asc'"
                class="size-3.5"
                aria-hidden="true"
            />
            <ArrowDown
                v-else-if="direction === 'desc'"
                class="size-3.5"
                aria-hidden="true"
            />
            <ArrowUpDown
                v-else
                class="size-3.5 text-muted-foreground/60"
                aria-hidden="true"
            />
        </button>
    </TableHead>
</template>
