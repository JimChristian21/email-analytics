<script setup lang="ts">
import { Search } from '@lucide/vue';
import { Input } from '@/components/ui/input';

defineProps<{ placeholder?: string; label?: string }>();

const model = defineModel<string | null | undefined>();
</script>

<template>
    <div class="relative w-full sm:max-w-xs">
        <Search
            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
        <Input
            :model-value="model ?? ''"
            type="search"
            class="pl-8"
            :placeholder="placeholder ?? 'Search…'"
            :aria-label="label ?? placeholder ?? 'Search'"
            @update:model-value="model = String($event)"
        />
    </div>
</template>
