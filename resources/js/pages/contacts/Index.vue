<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Download, Pencil, Plus, Trash2, Users } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ContactImportDialog from '@/components/contacts/ContactImportDialog.vue';
import DataPagination from '@/components/DataPagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchInput from '@/components/SearchInput.vue';
import SortableHead from '@/components/SortableHead.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useConfirm } from '@/composables/useConfirm';
import { useFilters } from '@/composables/useFilters';
import { useSort } from '@/composables/useSort';
import { formatDate } from '@/lib/format';
import {
    bulk,
    create,
    destroy,
    edit,
    exportMethod,
    index,
    show,
} from '@/routes/contacts';
import { index as groupsIndex } from '@/routes/groups';
import type {
    Contact,
    ContactGroup,
    Option,
    Paginated,
    SortState,
} from '@/types';

const props = defineProps<{
    contacts: Paginated<Contact>;
    groups: ContactGroup[];
    filters: {
        search: string | null;
        status: string | null;
        group: number | null;
    };
    sort: SortState;
    statuses: Option[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Contacts', href: index() }] },
});

const { filters } = useFilters({ ...props.filters });
const { confirm } = useConfirm();
const { direction, toggle: toggleSort } = useSort(() => props.sort, {
    descFirst: ['created_at'],
});

const groupOptions = computed(() =>
    props.groups.map((group) => ({ value: group.id, label: group.name })),
);

const exportUrl = computed(() =>
    exportMethod.url({
        query: {
            search: filters.search ?? undefined,
            status: filters.status ?? undefined,
            group: filters.group ?? undefined,
        },
    }),
);

// Selection (current page only)
const selected = ref<number[]>([]);
const bulkGroup = ref<number | null>(null);

watch(
    () => props.contacts.data,
    () => (selected.value = []),
);

const allSelected = computed(
    () =>
        props.contacts.data.length > 0 &&
        selected.value.length === props.contacts.data.length,
);

function toggleAll(value: boolean | 'indeterminate'): void {
    selected.value = value === true ? props.contacts.data.map((c) => c.id) : [];
}

function toggle(id: number, value: boolean | 'indeterminate'): void {
    selected.value =
        value === true
            ? [...selected.value, id]
            : selected.value.filter((selectedId) => selectedId !== id);
}

function runBulk(action: 'add_to_group' | 'remove_from_group'): void {
    router.visit(bulk(), {
        data: { action, ids: selected.value, group_id: bulkGroup.value },
        preserveScroll: true,
    });
}

async function bulkDelete(): Promise<void> {
    const confirmed = await confirm({
        title: `Delete ${selected.value.length} contact(s)?`,
        description:
            'Their sending history is kept, but the contacts themselves are removed permanently.',
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(bulk(), {
            data: { action: 'delete', ids: selected.value },
            preserveScroll: true,
        });
    }
}

async function remove(contact: Contact): Promise<void> {
    const confirmed = await confirm({
        title: `Delete ${contact.email}?`,
        description: 'This cannot be undone.',
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(destroy(contact), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Contacts" />

    <PageHeader
        title="Contacts"
        description="People you can send email to. Duplicate addresses are prevented."
    >
        <Button variant="outline" as-child>
            <Link :href="groupsIndex()"><Users /> Groups</Link>
        </Button>
        <ContactImportDialog :groups="groups" />
        <Button variant="outline" as-child>
            <a :href="exportUrl"><Download /> Export</a>
        </Button>
        <Button as-child>
            <Link :href="create()"><Plus /> New contact</Link>
        </Button>
    </PageHeader>

    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
        <SearchInput
            v-model="filters.search"
            placeholder="Search name, email or company"
        />
        <NativeSelect
            v-model="filters.status"
            class="sm:w-44"
            placeholder="All statuses"
            :options="statuses"
            aria-label="Filter by status"
        />
        <NativeSelect
            v-model="filters.group"
            class="sm:w-44"
            placeholder="All groups"
            :options="groupOptions"
            aria-label="Filter by group"
        />
    </div>

    <div
        v-if="selected.length"
        class="flex flex-wrap items-center gap-2 rounded-md border bg-muted/40 p-2"
        role="region"
        aria-label="Bulk actions"
    >
        <span class="px-2 text-sm font-medium">
            {{ selected.length }} selected
        </span>
        <NativeSelect
            v-model="bulkGroup"
            class="w-44"
            placeholder="Choose group…"
            :options="groupOptions"
            aria-label="Group for bulk action"
        />
        <Button
            size="sm"
            variant="outline"
            :disabled="!bulkGroup"
            @click="runBulk('add_to_group')"
        >
            Add to group
        </Button>
        <Button
            size="sm"
            variant="outline"
            :disabled="!bulkGroup"
            @click="runBulk('remove_from_group')"
        >
            Remove from group
        </Button>
        <Button size="sm" variant="destructive" @click="bulkDelete">
            <Trash2 /> Delete
        </Button>
    </div>

    <EmptyState
        v-if="contacts.data.length === 0"
        :icon="Users"
        title="No contacts found"
        :description="
            filters.search || filters.status || filters.group
                ? 'Try adjusting your filters.'
                : 'Add your first contact or import a CSV file.'
        "
    >
        <Button as-child>
            <Link :href="create()"><Plus /> New contact</Link>
        </Button>
    </EmptyState>

    <div v-else class="rounded-md border">
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead class="w-10">
                        <Checkbox
                            :model-value="allSelected"
                            aria-label="Select all contacts on this page"
                            @update:model-value="toggleAll"
                        />
                    </TableHead>
                    <SortableHead
                        label="Contact"
                        :direction="direction('contact')"
                        @toggle="toggleSort('contact')"
                    />
                    <SortableHead
                        label="Company"
                        class="hidden md:table-cell"
                        :direction="direction('company')"
                        @toggle="toggleSort('company')"
                    />
                    <TableHead class="hidden lg:table-cell">Groups</TableHead>
                    <SortableHead
                        label="Status"
                        :direction="direction('status')"
                        @toggle="toggleSort('status')"
                    />
                    <SortableHead
                        label="Added"
                        class="hidden md:table-cell"
                        :direction="direction('created_at')"
                        @toggle="toggleSort('created_at')"
                    />
                    <TableHead class="w-24"
                        ><span class="sr-only">Actions</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="contact in contacts.data" :key="contact.id">
                    <TableCell>
                        <Checkbox
                            :model-value="selected.includes(contact.id)"
                            :aria-label="`Select ${contact.email}`"
                            @update:model-value="toggle(contact.id, $event)"
                        />
                    </TableCell>
                    <TableCell>
                        <Link
                            :href="show(contact)"
                            class="font-medium hover:underline"
                        >
                            {{ contact.full_name || contact.email }}
                        </Link>
                        <p
                            v-if="contact.full_name"
                            class="text-sm text-muted-foreground"
                        >
                            {{ contact.email }}
                        </p>
                    </TableCell>
                    <TableCell class="hidden md:table-cell">
                        {{ contact.company ?? '—' }}
                    </TableCell>
                    <TableCell class="hidden lg:table-cell">
                        <div class="flex flex-wrap gap-1">
                            <Badge
                                v-for="group in contact.groups"
                                :key="group.id"
                                variant="secondary"
                            >
                                {{ group.name }}
                            </Badge>
                        </div>
                    </TableCell>
                    <TableCell
                        ><StatusBadge :status="contact.status"
                    /></TableCell>
                    <TableCell class="hidden md:table-cell">
                        {{ formatDate(contact.created_at) }}
                    </TableCell>
                    <TableCell>
                        <div class="flex justify-end gap-1">
                            <Button variant="ghost" size="icon-sm" as-child>
                                <Link
                                    :href="edit(contact)"
                                    :aria-label="`Edit ${contact.email}`"
                                >
                                    <Pencil />
                                </Link>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Delete ${contact.email}`"
                                @click="remove(contact)"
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
        :from="contacts.meta.from"
        :to="contacts.meta.to"
        :total="contacts.meta.total"
        :links="contacts.meta.links"
    />
</template>
