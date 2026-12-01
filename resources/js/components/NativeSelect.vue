<script setup lang="ts" generic="T extends string | number">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import type { Option } from '@/types';

defineProps<{
    options: Option<T>[];
    placeholder?: string;
    class?: HTMLAttributes['class'];
}>();

const model = defineModel<T | null | undefined>();
</script>

<template>
    <select
        v-model="model"
        :class="
            cn(
                'h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-invalid:border-destructive dark:bg-input/30 [&>option]:bg-background',
                $props.class,
            )
        "
    >
        <option v-if="placeholder !== undefined" :value="null">
            {{ placeholder }}
        </option>
        <option
            v-for="option in options"
            :key="option.value"
            :value="option.value"
        >
            {{ option.label }}
        </option>
    </select>
</template>
