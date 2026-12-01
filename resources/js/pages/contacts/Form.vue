<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show, store, update } from '@/routes/contacts';
import type { Contact } from '@/types';

const props = defineProps<{
    contact: Contact | null;
    groups: { id: number; name: string }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Contacts', href: index() }] },
});

const form = useForm({
    email: props.contact?.email ?? '',
    first_name: props.contact?.first_name ?? '',
    last_name: props.contact?.last_name ?? '',
    company: props.contact?.company ?? '',
    group_ids: props.contact?.groups?.map((group) => group.id) ?? [],
});

function toggleGroup(id: number, checked: boolean | 'indeterminate'): void {
    form.group_ids =
        checked === true
            ? [...form.group_ids, id]
            : form.group_ids.filter((groupId) => groupId !== id);
}

function submit(): void {
    form.submit(props.contact ? update(props.contact) : store());
}
</script>

<template>
    <Head :title="contact ? 'Edit contact' : 'New contact'" />

    <PageHeader :title="contact ? 'Edit contact' : 'New contact'" />

    <Card class="max-w-2xl">
        <CardContent>
            <form class="space-y-6" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="email">Email address</Label>
                    <Input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="off"
                        :aria-invalid="!!form.errors.email"
                    />
                    <InputError :message="form.errors.email" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="first_name">First name</Label>
                        <Input id="first_name" v-model="form.first_name" />
                        <InputError :message="form.errors.first_name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="last_name">Last name</Label>
                        <Input id="last_name" v-model="form.last_name" />
                        <InputError :message="form.errors.last_name" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="company">Company</Label>
                    <Input id="company" v-model="form.company" />
                    <InputError :message="form.errors.company" />
                </div>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Groups</legend>
                    <p
                        v-if="groups.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No groups yet.
                    </p>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <Label
                            v-for="group in groups"
                            :key="group.id"
                            class="flex items-center gap-3 font-normal"
                        >
                            <Checkbox
                                :model-value="form.group_ids.includes(group.id)"
                                @update:model-value="
                                    toggleGroup(group.id, $event)
                                "
                            />
                            {{ group.name }}
                        </Label>
                    </div>
                    <InputError :message="form.errors.group_ids" />
                </fieldset>

                <div class="flex gap-2">
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        Save
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="contact ? show(contact) : index()"
                            >Cancel</Link
                        >
                    </Button>
                </div>
            </form>
        </CardContent>
    </Card>
</template>
