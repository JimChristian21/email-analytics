<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { importMethod } from '@/routes/contacts';
import type { ContactGroup } from '@/types';

const props = defineProps<{ groups: ContactGroup[] }>();

/** Dropdown value meaning "create a new group from this import". */
const NEW_GROUP = 'new';

const open = ref(false);

/** null = no group, a number = existing group id, NEW_GROUP = create one. */
const groupChoice = ref<number | string | null>(null);

const groupOptions = computed(() => [
    ...props.groups.map((g) => ({ value: g.id, label: g.name })),
    { value: NEW_GROUP, label: '+ Create a new group…' },
]);

const form = useForm<{
    file: File | null;
    group_id: number | null;
    new_group_name: string;
    update_existing: boolean;
}>({
    file: null,
    group_id: null,
    new_group_name: '',
    update_existing: false,
});

function onFile(event: Event): void {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function submit(): void {
    const choice = groupChoice.value;

    form.transform((data) => ({
        file: data.file,
        update_existing: data.update_existing ? 1 : 0,
        ...(typeof choice === 'number' ? { group_id: choice } : {}),
        ...(choice === NEW_GROUP
            ? { new_group_name: data.new_group_name }
            : {}),
    })).submit(importMethod(), {
        forceFormData: true,
        onSuccess: () => {
            form.reset();
            groupChoice.value = null;
            open.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button variant="outline"><Upload /> Import</Button>
        </DialogTrigger>
        <DialogContent>
            <form class="space-y-6" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Import contacts</DialogTitle>
                    <DialogDescription>
                        Upload a CSV with a header row. Supported columns:
                        <code>email</code> (required), <code>first_name</code>,
                        <code>last_name</code>, <code>company</code>,
                        <code>groups</code>. Separate several groups with
                        <code>;</code> — missing groups are created.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="import-file">CSV file</Label>
                    <Input
                        id="import-file"
                        type="file"
                        accept=".csv,text/csv"
                        required
                        @change="onFile"
                    />
                    <InputError :message="form.errors.file" />
                </div>

                <div class="grid gap-2">
                    <Label for="import-group">Add to group (optional)</Label>
                    <NativeSelect
                        id="import-group"
                        v-model="groupChoice"
                        placeholder="No group"
                        :options="groupOptions"
                    />
                    <InputError :message="form.errors.group_id" />
                </div>

                <div v-if="groupChoice === NEW_GROUP" class="grid gap-2">
                    <Label for="import-new-group">New group name</Label>
                    <Input
                        id="import-new-group"
                        v-model="form.new_group_name"
                        required
                        maxlength="100"
                        placeholder="e.g. Trade show leads"
                        :aria-invalid="!!form.errors.new_group_name"
                    />
                    <InputError :message="form.errors.new_group_name" />
                </div>

                <Label class="flex items-center gap-3 font-normal">
                    <Checkbox v-model="form.update_existing" />
                    Update names and companies of existing contacts
                </Label>

                <DialogFooter>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        Import
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
