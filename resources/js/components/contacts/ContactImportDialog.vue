<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Upload } from '@lucide/vue';
import { ref } from 'vue';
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

defineProps<{ groups: ContactGroup[] }>();

const open = ref(false);

const form = useForm<{
    file: File | null;
    group_id: number | null;
    update_existing: boolean;
}>({
    file: null,
    group_id: null,
    update_existing: false,
});

function onFile(event: Event): void {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        update_existing: data.update_existing ? 1 : 0,
    })).submit(importMethod(), {
        forceFormData: true,
        onSuccess: () => {
            form.reset();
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
                        <code>last_name</code>, <code>company</code>.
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
                        v-model="form.group_id"
                        placeholder="No group"
                        :options="
                            groups.map((g) => ({ value: g.id, label: g.name }))
                        "
                    />
                    <InputError :message="form.errors.group_id" />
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
