<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Copy, Send, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import EmailPreview from '@/components/EmailPreview.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useConfirm } from '@/composables/useConfirm';
import {
    destroy,
    duplicate,
    index,
    preview,
    store,
    test,
    update,
} from '@/routes/templates';
import type { EmailTemplate } from '@/types';

const props = defineProps<{
    template: EmailTemplate | null;
    variables: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Templates', href: index() }] },
});

const { confirm } = useConfirm();
const tab = ref<'edit' | 'preview'>('edit');
const sendingTest = ref(false);
// Bumped after each save so the server-rendered preview reloads.
const previewVersion = ref(0);

const form = useForm({
    name: props.template?.name ?? '',
    subject: props.template?.subject ?? '',
    from_name: props.template?.from_name ?? '',
    from_email: props.template?.from_email ?? '',
    html_body: props.template?.html_body ?? '<p>Hi {{first_name}},</p><p></p>',
});

function submit(): void {
    form.submit(props.template ? update(props.template) : store(), {
        preserveScroll: true,
        onSuccess: () => previewVersion.value++,
    });
}

function sendTest(): void {
    if (!props.template) {
        return;
    }

    router.visit(test(props.template), {
        preserveScroll: true,
        onStart: () => (sendingTest.value = true),
        onFinish: () => (sendingTest.value = false),
    });
}

async function remove(): Promise<void> {
    if (!props.template) {
        return;
    }

    const confirmed = await confirm({
        title: `Delete "${props.template.name}"?`,
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(destroy(props.template));
    }
}
</script>

<template>
    <Head :title="template ? template.name : 'New template'" />

    <PageHeader :title="template ? 'Edit template' : 'New template'">
        <template v-if="template">
            <Button
                variant="outline"
                :disabled="sendingTest || form.isDirty"
                :title="
                    form.isDirty
                        ? 'Save changes before sending a test'
                        : undefined
                "
                @click="sendTest"
            >
                <Spinner v-if="sendingTest" />
                <Send v-else />
                Send test to me
            </Button>
            <Button variant="outline" as-child>
                <Link :href="duplicate(template)" as="button"
                    ><Copy /> Duplicate</Link
                >
            </Button>
            <Button variant="outline" @click="remove"><Trash2 /> Delete</Button>
        </template>
    </PageHeader>

    <form class="space-y-6" @submit.prevent="submit">
        <Card>
            <CardContent class="grid gap-6 md:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="name">Template name</Label>
                    <Input id="name" v-model="form.name" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="subject">Subject</Label>
                    <Input
                        id="subject"
                        v-model="form.subject"
                        required
                        placeholder="Hello {{first_name}}"
                    />
                    <InputError :message="form.errors.subject" />
                </div>
                <div class="grid gap-2">
                    <Label for="from_name">From name (optional)</Label>
                    <Input id="from_name" v-model="form.from_name" />
                    <InputError :message="form.errors.from_name" />
                </div>
                <div class="grid gap-2">
                    <Label for="from_email">From email (optional)</Label>
                    <Input
                        id="from_email"
                        v-model="form.from_email"
                        type="email"
                        aria-describedby="from_help"
                    />
                    <InputError :message="form.errors.from_email" />
                </div>
                <p
                    id="from_help"
                    class="text-xs text-muted-foreground md:col-span-2"
                >
                    Emails started from this template are sent from this
                    address. Leave empty to use the sender from Mail settings.
                    The address's domain must be verified with your email
                    provider.
                </p>
            </CardContent>
        </Card>

        <Tabs v-model="tab">
            <TabsList>
                <TabsTrigger value="edit">Edit</TabsTrigger>
                <TabsTrigger value="preview">Preview</TabsTrigger>
            </TabsList>
            <TabsContent value="edit" class="space-y-2">
                <Label for="html_body" class="sr-only">Body</Label>
                <RichTextEditor
                    id="html_body"
                    v-model="form.html_body"
                    :variables="variables"
                    :invalid="!!form.errors.html_body"
                />
                <InputError :message="form.errors.html_body" />
                <p class="text-xs text-muted-foreground">
                    Variables such as <code v-text="'{{first_name}}'" /> are
                    replaced per recipient. Unknown variables are left as-is.
                </p>
            </TabsContent>
            <TabsContent value="preview" class="space-y-2">
                <p class="text-sm text-muted-foreground">
                    <template v-if="template && !form.isDirty">
                        Rendered with sample data (Jane Doe, Example Inc.).
                    </template>
                    <template v-else>
                        Unsaved preview — variables are shown unreplaced.
                    </template>
                </p>
                <EmailPreview
                    v-if="template && !form.isDirty"
                    :key="previewVersion"
                    title="Template preview"
                    :src="preview.url(template)"
                />
                <EmailPreview
                    v-else
                    title="Template preview"
                    :html="form.html_body"
                />
            </TabsContent>
        </Tabs>

        <div class="flex gap-2">
            <Button type="submit" :disabled="form.processing">
                <Spinner v-if="form.processing" />
                Save template
            </Button>
            <Button variant="outline" as-child>
                <Link :href="index()">Back</Link>
            </Button>
        </div>
    </form>
</template>
