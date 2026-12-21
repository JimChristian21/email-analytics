<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Copy, FileText, Pencil, Plus, Trash2 } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchInput from '@/components/SearchInput.vue';
import SortableHead from '@/components/SortableHead.vue';
import { Button } from '@/components/ui/button';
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
import { formatDateTime } from '@/lib/format';
import { create, destroy, duplicate, edit, index } from '@/routes/templates';
import type { EmailTemplate, Paginated, SortState } from '@/types';

const props = defineProps<{
    templates: Paginated<EmailTemplate>;
    filters: { search: string | null };
    sort: SortState;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Templates', href: index() }] },
});

const { filters } = useFilters({ ...props.filters });
const { confirm } = useConfirm();
const { direction, toggle } = useSort(() => props.sort, {
    descFirst: ['updated_at'],
});

async function remove(template: EmailTemplate): Promise<void> {
    const confirmed = await confirm({
        title: `Delete "${template.name}"?`,
        description: 'Emails already sent with this template are not affected.',
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(destroy(template), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Templates" />

    <PageHeader
        title="Templates"
        description="Reusable email content with personalisation variables."
    >
        <Button as-child>
            <Link :href="create()"><Plus /> New template</Link>
        </Button>
    </PageHeader>

    <SearchInput v-model="filters.search" placeholder="Search templates" />

    <EmptyState
        v-if="templates.data.length === 0"
        :icon="FileText"
        title="No templates found"
        :description="
            filters.search
                ? 'Try a different search.'
                : 'Create a template to reuse content across emails.'
        "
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
                        label="Subject"
                        class="hidden md:table-cell"
                        :direction="direction('subject')"
                        @toggle="toggle('subject')"
                    />
                    <SortableHead
                        label="Updated"
                        class="hidden md:table-cell"
                        :direction="direction('updated_at')"
                        @toggle="toggle('updated_at')"
                    />
                    <TableHead class="w-32"
                        ><span class="sr-only">Actions</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="template in templates.data" :key="template.id">
                    <TableCell>
                        <Link
                            :href="edit(template)"
                            class="font-medium hover:underline"
                        >
                            {{ template.name }}
                        </Link>
                    </TableCell>
                    <TableCell
                        class="hidden text-muted-foreground md:table-cell"
                    >
                        {{ template.subject }}
                    </TableCell>
                    <TableCell class="hidden md:table-cell">
                        {{ formatDateTime(template.updated_at) }}
                    </TableCell>
                    <TableCell>
                        <div class="flex justify-end gap-1">
                            <Button variant="ghost" size="icon-sm" as-child>
                                <Link
                                    :href="edit(template)"
                                    :aria-label="`Edit ${template.name}`"
                                >
                                    <Pencil />
                                </Link>
                            </Button>
                            <Button variant="ghost" size="icon-sm" as-child>
                                <Link
                                    :href="duplicate(template)"
                                    as="button"
                                    :aria-label="`Duplicate ${template.name}`"
                                >
                                    <Copy />
                                </Link>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Delete ${template.name}`"
                                @click="remove(template)"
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
        :from="templates.meta.from"
        :to="templates.meta.to"
        :total="templates.meta.total"
        :links="templates.meta.links"
    />
</template>
