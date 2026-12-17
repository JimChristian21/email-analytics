<script setup lang="ts">
import { useDebounceFn } from '@vueuse/core';
import { AlertTriangle, X } from '@lucide/vue';
import { ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { search as searchRoute } from '@/routes/contacts';
import type { ContactGroup, ContactOption } from '@/types';

const props = withDefaults(
    defineProps<{
        groups: ContactGroup[];
        /** Distinguishes the ids when several pickers share a page. */
        idPrefix?: string;
        /** Visible field name, e.g. "To". */
        label?: string;
    }>(),
    { idPrefix: 'recipient', label: '' },
);

const contacts = defineModel<ContactOption[]>('contacts', { required: true });
const groupIds = defineModel<number[]>('groupIds', { required: true });

const query = ref('');
const results = ref<ContactOption[]>([]);
const loading = ref(false);
const failed = ref(false);

const search = useDebounceFn(async (term: string) => {
    if (term.trim().length < 2) {
        results.value = [];

        return;
    }

    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(searchRoute.url({ query: { q: term } }), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Search failed (${response.status})`);
        }

        results.value = (await response.json()) as ContactOption[];
    } catch {
        failed.value = true;
        results.value = [];
    } finally {
        loading.value = false;
    }
}, 250);

watch(query, (term) => void search(term));

function add(contact: ContactOption): void {
    if (!contacts.value.some((c) => c.id === contact.id)) {
        contacts.value = [...contacts.value, contact];
    }

    query.value = '';
    results.value = [];
}

function remove(id: number): void {
    contacts.value = contacts.value.filter((c) => c.id !== id);
}

function toggleGroup(id: number, checked: boolean | 'indeterminate'): void {
    groupIds.value =
        checked === true
            ? [...groupIds.value, id]
            : groupIds.value.filter((groupId) => groupId !== id);
}
</script>

<template>
    <div class="space-y-6">
        <div class="space-y-2">
            <Label :for="`${props.idPrefix}-search`">
                {{ props.label ? `${props.label}: contacts` : 'Contacts' }}
            </Label>
            <div class="relative">
                <Input
                    :id="`${props.idPrefix}-search`"
                    v-model="query"
                    type="search"
                    placeholder="Search contacts by name or email…"
                    autocomplete="off"
                    role="combobox"
                    :aria-expanded="results.length > 0"
                    :aria-controls="`${props.idPrefix}-results`"
                />
                <Spinner v-if="loading" class="absolute top-2.5 right-3" />
                <ul
                    v-if="results.length"
                    :id="`${props.idPrefix}-results`"
                    role="listbox"
                    class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-md border bg-popover p-1 shadow-md"
                >
                    <li
                        v-for="contact in results"
                        :key="contact.id"
                        role="option"
                        :aria-selected="false"
                    >
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-left text-sm hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                            @click="add(contact)"
                        >
                            <span class="truncate">
                                {{ contact.full_name || contact.email }}
                                <span
                                    v-if="contact.full_name"
                                    class="text-muted-foreground"
                                >
                                    · {{ contact.email }}
                                </span>
                            </span>
                            <Badge v-if="!contact.can_receive" variant="outline"
                                >Will be skipped</Badge
                            >
                        </button>
                    </li>
                </ul>
            </div>
            <p v-if="failed" class="text-sm text-destructive">
                Search failed. Please try again.
            </p>
            <p
                v-else-if="
                    query.length >= 2 && !loading && results.length === 0
                "
                class="text-sm text-muted-foreground"
            >
                No matching contacts.
            </p>

            <ul
                v-if="contacts.length"
                class="flex flex-wrap gap-2"
                :aria-label="
                    props.label
                        ? `Selected ${props.label} contacts`
                        : 'Selected contacts'
                "
            >
                <li v-for="contact in contacts" :key="contact.id">
                    <Badge variant="secondary" class="gap-1 py-1 pr-1">
                        <AlertTriangle
                            v-if="!contact.can_receive"
                            class="text-amber-600"
                            aria-label="Unsubscribed or suppressed — will be skipped"
                        />
                        {{ contact.full_name || contact.email }}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            class="size-5"
                            :aria-label="`Remove ${contact.email}`"
                            @click="remove(contact.id)"
                        >
                            <X />
                        </Button>
                    </Badge>
                </li>
            </ul>
        </div>

        <fieldset class="space-y-2">
            <legend class="text-sm font-medium">
                {{ props.label ? `${props.label}: groups` : 'Groups' }}
            </legend>
            <p v-if="groups.length === 0" class="text-sm text-muted-foreground">
                No groups yet.
            </p>
            <div class="grid gap-2 sm:grid-cols-2">
                <Label
                    v-for="group in groups"
                    :key="group.id"
                    class="flex items-center gap-3 font-normal"
                >
                    <Checkbox
                        :model-value="groupIds.includes(group.id)"
                        @update:model-value="toggleGroup(group.id, $event)"
                    />
                    {{ group.name }}
                    <span class="text-muted-foreground"
                        >({{ group.contacts_count ?? 0 }})</span
                    >
                </Label>
            </div>
        </fieldset>

        <p v-if="!props.label" class="text-xs text-muted-foreground">
            Duplicates across contacts and groups are sent once. Unsubscribed
            and suppressed contacts are skipped automatically.
        </p>
    </div>
</template>
