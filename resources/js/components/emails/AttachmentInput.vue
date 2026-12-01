<script setup lang="ts">
import { Paperclip, Undo2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatBytes } from '@/lib/format';
import type { Attachment } from '@/types';

const props = defineProps<{
    existing: Attachment[];
    rules: { extensions: string[]; maxFileKb: number; maxTotalBytes: number };
}>();

const files = defineModel<File[]>('files', { required: true });
const removed = defineModel<number[]>('removed', { required: true });

const input = ref<InstanceType<typeof Input> | null>(null);
const clientError = ref<string | null>(null);

const accept = computed(() =>
    props.rules.extensions.map((ext) => `.${ext}`).join(','),
);

const totalBytes = computed(
    () =>
        files.value.reduce((sum, file) => sum + file.size, 0) +
        props.existing
            .filter((file) => !removed.value.includes(file.id))
            .reduce((sum, file) => sum + file.size, 0),
);

function onSelect(event: Event): void {
    const target = event.target as HTMLInputElement;
    clientError.value = null;

    for (const file of Array.from(target.files ?? [])) {
        const ext = file.name.split('.').pop()?.toLowerCase() ?? '';

        if (!props.rules.extensions.includes(ext)) {
            clientError.value = `${file.name}: file type not allowed.`;
            continue;
        }

        if (file.size > props.rules.maxFileKb * 1024) {
            clientError.value = `${file.name} is larger than ${formatBytes(props.rules.maxFileKb * 1024)}.`;
            continue;
        }

        files.value = [...files.value, file];
    }

    if (totalBytes.value > props.rules.maxTotalBytes) {
        clientError.value = `Attachments exceed ${formatBytes(props.rules.maxTotalBytes)} in total.`;
    }

    target.value = '';
}

function toggleExisting(id: number): void {
    removed.value = removed.value.includes(id)
        ? removed.value.filter((r) => r !== id)
        : [...removed.value, id];
}
</script>

<template>
    <div class="space-y-3">
        <Input
            id="attachments"
            ref="input"
            type="file"
            multiple
            :accept="accept"
            @change="onSelect"
        />
        <p v-if="clientError" class="text-sm text-destructive">
            {{ clientError }}
        </p>

        <ul
            v-if="existing.length || files.length"
            class="divide-y rounded-md border text-sm"
        >
            <li
                v-for="file in existing"
                :key="`e-${file.id}`"
                class="flex items-center justify-between gap-2 px-3 py-2"
                :class="
                    removed.includes(file.id) &&
                    'text-muted-foreground line-through'
                "
            >
                <span class="flex min-w-0 items-center gap-2">
                    <Paperclip class="size-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ file.name }}</span>
                    <span class="text-muted-foreground">{{
                        formatBytes(file.size)
                    }}</span>
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="
                        removed.includes(file.id)
                            ? `Keep ${file.name}`
                            : `Remove ${file.name}`
                    "
                    @click="toggleExisting(file.id)"
                >
                    <Undo2 v-if="removed.includes(file.id)" />
                    <X v-else />
                </Button>
            </li>
            <li
                v-for="(file, index) in files"
                :key="`n-${index}-${file.name}`"
                class="flex items-center justify-between gap-2 px-3 py-2"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <Paperclip class="size-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ file.name }}</span>
                    <span class="text-muted-foreground"
                        >{{ formatBytes(file.size) }} · new</span
                    >
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="`Remove ${file.name}`"
                    @click="files = files.filter((_, i) => i !== index)"
                >
                    <X />
                </Button>
            </li>
        </ul>
        <p class="text-xs text-muted-foreground">
            Up to {{ formatBytes(rules.maxFileKb * 1024) }} per file,
            {{ formatBytes(rules.maxTotalBytes) }} total. Allowed:
            {{ rules.extensions.join(', ') }}.
        </p>
    </div>
</template>
