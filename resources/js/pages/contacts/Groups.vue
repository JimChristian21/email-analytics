<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2, Users } from '@lucide/vue';
import { ref } from 'vue';
import DataPagination from '@/components/DataPagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import { useSort } from '@/composables/useSort';
import { index as contactsIndex } from '@/routes/contacts';
import { destroy, index, store, update } from '@/routes/groups';
import type { ContactGroup, Paginated, SortState } from '@/types';

const props = defineProps<{
    groups: Paginated<ContactGroup>;
    sort: SortState;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Contacts', href: contactsIndex() },
            { title: 'Groups', href: index() },
        ],
    },
});

const { confirm } = useConfirm();
const { direction, toggle } = useSort(() => props.sort, {
    descFirst: ['contacts'],
});
const open = ref(false);
const editing = ref<ContactGroup | null>(null);
const form = useForm({ name: '', description: '' });

function openForm(group: ContactGroup | null = null): void {
    editing.value = group;
    form.clearErrors();
    form.name = group?.name ?? '';
    form.description = group?.description ?? '';
    open.value = true;
}

function submit(): void {
    form.submit(editing.value ? update(editing.value) : store(), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}

async function remove(group: ContactGroup): Promise<void> {
    const confirmed = await confirm({
        title: `Delete group "${group.name}"?`,
        description: 'Contacts in this group are not deleted.',
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(destroy(group), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Contact groups" />

    <PageHeader
        title="Contact groups"
        description="Organise contacts to send to many people at once."
    >
        <Button @click="openForm()"><Plus /> New group</Button>
    </PageHeader>

    <EmptyState
        v-if="groups.data.length === 0"
        :icon="Users"
        title="No groups yet"
        description="Create a group, then add contacts to it from the contacts list or during CSV import."
    />

    <div v-else class="rounded-md border">
        <Table>
            <TableHeader>
                <TableRow>
                    <SortableHead
                        label="Name"
                        :direction="direction('name')"
                        @toggle="toggle('name')"
                    />
                    <SortableHead
                        label="Description"
                        class="hidden md:table-cell"
                        :direction="direction('description')"
                        @toggle="toggle('description')"
                    />
                    <SortableHead
                        label="Contacts"
                        align="right"
                        class="text-right"
                        :direction="direction('contacts')"
                        @toggle="toggle('contacts')"
                    />
                    <TableHead class="w-24"
                        ><span class="sr-only">Actions</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="group in groups.data" :key="group.id">
                    <TableCell>
                        <Link
                            :href="
                                contactsIndex({ query: { group: group.id } })
                            "
                            class="font-medium hover:underline"
                        >
                            {{ group.name }}
                        </Link>
                    </TableCell>
                    <TableCell
                        class="hidden text-muted-foreground md:table-cell"
                    >
                        {{ group.description ?? '—' }}
                    </TableCell>
                    <TableCell class="text-right">{{
                        group.contacts_count
                    }}</TableCell>
                    <TableCell>
                        <div class="flex justify-end gap-1">
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Edit ${group.name}`"
                                @click="openForm(group)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Delete ${group.name}`"
                                @click="remove(group)"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>

    <DataPagination
        :from="groups.meta.from"
        :to="groups.meta.to"
        :total="groups.meta.total"
        :links="groups.meta.links"
    />

    <Dialog v-model:open="open">
        <DialogContent>
            <form class="space-y-6" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? 'Edit group' : 'New group'
                    }}</DialogTitle>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="group-name">Name</Label>
                    <Input id="group-name" v-model="form.name" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="group-description">Description</Label>
                    <Textarea
                        id="group-description"
                        v-model="form.description"
                    />
                    <InputError :message="form.errors.description" />
                </div>
                <DialogFooter>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        Save
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
