<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Mail, Plus } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import EmailPerformanceTable from '@/components/emails/EmailPerformanceTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchInput from '@/components/SearchInput.vue';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/composables/useFilters';
import { create, index } from '@/routes/emails';
import type { Email, Option, Paginated, SortState } from '@/types';

const props = defineProps<{
    emails: Paginated<Email>;
    filters: { search: string | null; status: string | null };
    sort: SortState;
    statuses: Option[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Emails', href: index() }] },
});

const { filters } = useFilters({ ...props.filters });
</script>

<template>
    <Head title="Emails" />

    <PageHeader title="Emails" description="Drafts, scheduled and sent emails.">
        <Button as-child>
            <Link :href="create()"><Plus /> Compose</Link>
        </Button>
    </PageHeader>

    <div class="flex flex-col gap-2 sm:flex-row">
        <SearchInput v-model="filters.search" placeholder="Search by subject" />
        <NativeSelect
            v-model="filters.status"
            class="sm:w-44"
            placeholder="All statuses"
            :options="statuses"
            aria-label="Filter by status"
        />
    </div>

    <EmptyState
        v-if="emails.data.length === 0"
        :icon="Mail"
        title="No emails found"
        :description="
            filters.search || filters.status
                ? 'Try adjusting your filters.'
                : 'Compose your first email.'
        "
    >
        <Button as-child>
            <Link :href="create()"><Plus /> Compose</Link>
        </Button>
    </EmptyState>

    <template v-else>
        <EmailPerformanceTable :emails="emails.data" :sort="sort" show-status />
        <DataPagination
            :from="emails.meta.from"
            :to="emails.meta.to"
            :total="emails.meta.total"
            :links="emails.meta.links"
        />
    </template>
</template>
