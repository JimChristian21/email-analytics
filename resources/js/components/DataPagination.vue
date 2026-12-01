<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { formatNumber } from '@/lib/format';
import type { PaginationLink } from '@/types';

const props = defineProps<{
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
}>();

// Laravel returns [prev, ...pages, next].
const prev = computed(() => props.links[0]);
const next = computed(() => props.links[props.links.length - 1]);
const pages = computed(() => props.links.slice(1, -1));
</script>

<template>
    <nav
        v-if="total > 0"
        class="flex flex-col items-center justify-between gap-3 sm:flex-row"
        aria-label="Pagination"
    >
        <p class="text-sm text-muted-foreground">
            Showing {{ formatNumber(from ?? 0) }}–{{ formatNumber(to ?? 0) }} of
            {{ formatNumber(total) }}
        </p>
        <div v-if="links.length > 3" class="flex items-center gap-1">
            <Button
                variant="outline"
                size="icon-sm"
                :disabled="!prev?.url"
                as-child
            >
                <component
                    :is="prev?.url ? Link : 'span'"
                    :href="prev?.url ?? undefined"
                    preserve-scroll
                    preserve-state
                    aria-label="Previous page"
                >
                    <ChevronLeft />
                </component>
            </Button>
            <template v-for="link in pages" :key="link.label">
                <span
                    v-if="!link.url"
                    class="px-2 text-sm text-muted-foreground"
                    aria-hidden="true"
                >
                    …
                </span>
                <Button
                    v-else
                    :variant="link.active ? 'default' : 'ghost'"
                    size="icon-sm"
                    as-child
                >
                    <Link
                        :href="link.url"
                        preserve-scroll
                        preserve-state
                        :aria-current="link.active ? 'page' : undefined"
                    >
                        {{ link.label }}
                    </Link>
                </Button>
            </template>
            <Button
                variant="outline"
                size="icon-sm"
                :disabled="!next?.url"
                as-child
            >
                <component
                    :is="next?.url ? Link : 'span'"
                    :href="next?.url ?? undefined"
                    preserve-scroll
                    preserve-state
                    aria-label="Next page"
                >
                    <ChevronRight />
                </component>
            </Button>
        </div>
    </nav>
</template>
