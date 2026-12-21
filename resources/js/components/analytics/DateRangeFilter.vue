<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { sortFromUrl } from '@/lib/sort';
import type { DateRange } from '@/types';

const props = defineProps<{ range: DateRange }>();

const local = reactive({ ...props.range });

const presets = [
    { label: '7 days', days: 7 },
    { label: '30 days', days: 30 },
    { label: '90 days', days: 90 },
];

function isoDate(date: Date): string {
    const offset = date.getTimezoneOffset() * 60_000;

    return new Date(date.getTime() - offset).toISOString().slice(0, 10);
}

function apply(): void {
    router.get(
        window.location.pathname,
        { ...sortFromUrl(), ...local },
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        },
    );
}

function preset(days: number): void {
    const to = new Date();
    const from = new Date();
    from.setDate(to.getDate() - (days - 1));
    local.from = isoDate(from);
    local.to = isoDate(to);
    apply();
}
</script>

<template>
    <form
        class="flex flex-wrap items-end gap-2"
        aria-label="Date range"
        @submit.prevent="apply"
    >
        <div class="flex gap-1" role="group" aria-label="Quick ranges">
            <Button
                v-for="item in presets"
                :key="item.days"
                type="button"
                variant="outline"
                size="sm"
                @click="preset(item.days)"
            >
                {{ item.label }}
            </Button>
        </div>
        <div class="grid gap-1">
            <Label for="range-from" class="text-xs">From</Label>
            <Input
                id="range-from"
                v-model="local.from"
                type="date"
                class="h-8 w-40"
                :max="local.to"
            />
        </div>
        <div class="grid gap-1">
            <Label for="range-to" class="text-xs">To</Label>
            <Input
                id="range-to"
                v-model="local.to"
                type="date"
                class="h-8 w-40"
                :min="local.from"
            />
        </div>
        <Button type="submit" size="sm">Apply</Button>
    </form>
</template>
