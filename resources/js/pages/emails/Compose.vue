<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { CalendarClock, Save, Send } from '@lucide/vue';
import { computed, ref } from 'vue';
import AttachmentInput from '@/components/emails/AttachmentInput.vue';
import RecipientPicker from '@/components/emails/RecipientPicker.vue';
import EmailPreview from '@/components/EmailPreview.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useConfirm } from '@/composables/useConfirm';
import { index, show, store, update } from '@/routes/emails';
import type {
    ContactGroup,
    ContactOption,
    DeliveryMode,
    Email,
    EmailTemplate,
} from '@/types';

type Intent = 'draft' | 'schedule' | 'send';

const props = defineProps<{
    email: Email | null;
    values: {
        email_template_id: number | null;
        subject: string;
        from_name: string | null;
        from_email: string | null;
        html_body: string;
        is_marketing: boolean;
        track_opens: boolean;
        track_clicks: boolean;
        send_copy: boolean;
        scheduled_at: string | null;
        delivery_mode: DeliveryMode;
        contacts: ContactOption[];
        group_ids: number[];
        cc_contacts: ContactOption[];
        cc_group_ids: number[];
        bcc_contacts: ContactOption[];
        bcc_group_ids: number[];
    };
    templates: Required<
        Pick<
            EmailTemplate,
            'id' | 'name' | 'subject' | 'from_name' | 'from_email' | 'html_body'
        >
    >[];
    defaultSender: { name: string; email: string };
    groups: ContactGroup[];
    variables: string[];
    attachmentRules: {
        extensions: string[];
        maxFileKb: number;
        maxTotalBytes: number;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Emails', href: index() }] },
});

const { confirm } = useConfirm();
const page = usePage();
const userEmail = computed(() => page.props.auth.user.email);

/** ISO string -> value for <input type="datetime-local"> in the user's timezone. */
function toLocalInput(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);
    const offset = date.getTimezoneOffset() * 60_000;

    return new Date(date.getTime() - offset).toISOString().slice(0, 16);
}

const selectedContacts = ref<ContactOption[]>([...props.values.contacts]);
const ccContacts = ref<ContactOption[]>([...props.values.cc_contacts]);
const bccContacts = ref<ContactOption[]>([...props.values.bcc_contacts]);
const pending = ref<Intent | null>(null);
const tab = ref<'write' | 'preview'>('write');

const form = useForm({
    intent: 'draft' as Intent,
    email_template_id: props.values.email_template_id,
    subject: props.values.subject,
    from_name: props.values.from_name ?? '',
    from_email: props.values.from_email ?? '',
    html_body: props.values.html_body,
    is_marketing: props.values.is_marketing,
    track_opens: props.values.track_opens,
    track_clicks: props.values.track_clicks,
    send_copy: props.values.send_copy,
    scheduled_at: toLocalInput(props.values.scheduled_at),
    delivery_mode: props.values.delivery_mode,
    group_ids: [...props.values.group_ids],
    cc_group_ids: [...props.values.cc_group_ids],
    bcc_group_ids: [...props.values.bcc_group_ids],
    attachments: [] as File[],
    remove_attachment_ids: [] as number[],
});

// Includes server-side keys that are not form fields (e.g. "recipients", "attachments.0").
const allErrors = computed(
    () => form.errors as Partial<Record<string, string>>,
);

const templateOptions = computed(() =>
    props.templates.map((t) => ({ value: t.id, label: t.name })),
);

/** One email addressed To/CC/BCC, so recipients see each other. */
const shared = computed({
    get: () => form.delivery_mode === 'shared',
    set: (value: boolean) => {
        form.delivery_mode = value ? 'shared' : 'individual';
    },
});

const recipientCount = computed(
    () =>
        selectedContacts.value.length +
        form.group_ids.length +
        (shared.value
            ? ccContacts.value.length +
              form.cc_group_ids.length +
              bccContacts.value.length +
              form.bcc_group_ids.length
            : 0),
);

async function applyTemplate(id: number | null | undefined): Promise<void> {
    const template = props.templates.find((t) => t.id === id);

    if (!template) {
        form.email_template_id = null;

        return;
    }

    if (form.html_body.trim() !== '' && form.html_body !== '<p></p>') {
        const confirmed = await confirm({
            title: `Use template "${template.name}"?`,
            description: 'This replaces the current sender, subject and body.',
            confirmText: 'Replace',
        });

        if (!confirmed) {
            return;
        }
    }

    form.email_template_id = template.id;
    form.subject = template.subject;
    form.from_name = template.from_name ?? '';
    form.from_email = template.from_email ?? '';
    form.html_body = template.html_body;
}

async function submit(intent: Intent): Promise<void> {
    if (intent === 'send') {
        const confirmed = await confirm({
            title: 'Send this email now?',
            description: shared.value
                ? 'One email goes to everyone in To, CC and BCC. Recipients see the To and CC addresses. This cannot be undone.'
                : `It will be queued for ${recipientCount.value === 1 ? 'the selected recipient' : 'all selected contacts and groups'}. This cannot be undone.`,
            confirmText: 'Send now',
        });

        if (!confirmed) {
            return;
        }
    }

    pending.value = intent;

    form.transform((data) => ({
        ...data,
        intent,
        contact_ids: selectedContacts.value.map((c) => c.id),
        cc_contact_ids: shared.value ? ccContacts.value.map((c) => c.id) : [],
        bcc_contact_ids: shared.value ? bccContacts.value.map((c) => c.id) : [],
        cc_group_ids: shared.value ? data.cc_group_ids : [],
        bcc_group_ids: shared.value ? data.bcc_group_ids : [],
        scheduled_at:
            intent === 'schedule' && data.scheduled_at
                ? new Date(data.scheduled_at).toISOString()
                : null,
        // Files require a multipart POST; Laravel reads the spoofed method.
        ...(props.email ? { _method: 'put' } : {}),
    })).post(props.email ? update.url(props.email) : store.url(), {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => (pending.value = null),
        onSuccess: () => form.reset('attachments', 'remove_attachment_ids'),
    });
}

const minSchedule = toLocalInput(new Date(Date.now() + 60_000).toISOString());
</script>

<template>
    <Head :title="email ? 'Edit email' : 'Compose email'" />

    <PageHeader
        :title="email ? 'Edit email' : 'Compose email'"
        :description="
            email?.status === 'scheduled'
                ? 'This email is scheduled. Saving as draft unschedules it.'
                : 'Write once, personalise for every recipient.'
        "
    />

    <form class="grid gap-6 xl:grid-cols-3" @submit.prevent="submit('draft')">
        <div class="space-y-6 xl:col-span-2">
            <Card>
                <CardContent class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="template">Start from template</Label>
                        <NativeSelect
                            id="template"
                            :model-value="form.email_template_id"
                            placeholder="Blank email"
                            :options="templateOptions"
                            @update:model-value="applyTemplate"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="from_name">From name</Label>
                            <Input
                                id="from_name"
                                v-model="form.from_name"
                                :placeholder="defaultSender.name"
                                :aria-invalid="!!form.errors.from_name"
                            />
                            <InputError :message="form.errors.from_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="from_email">From email</Label>
                            <Input
                                id="from_email"
                                v-model="form.from_email"
                                type="email"
                                :placeholder="defaultSender.email"
                                :aria-invalid="!!form.errors.from_email"
                                aria-describedby="from_help"
                            />
                            <InputError :message="form.errors.from_email" />
                        </div>
                        <p
                            id="from_help"
                            class="text-xs text-muted-foreground sm:col-span-2"
                        >
                            Leave empty to send as
                            {{ defaultSender.name }} &lt;{{
                                defaultSender.email
                            }}&gt; (Mail settings). The address's domain must be
                            verified with your email provider.
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="subject">Subject</Label>
                        <Input
                            id="subject"
                            v-model="form.subject"
                            required
                            :aria-invalid="!!form.errors.subject"
                        />
                        <InputError :message="form.errors.subject" />
                    </div>
                </CardContent>
            </Card>

            <Tabs v-model="tab">
                <TabsList>
                    <TabsTrigger value="write">Write</TabsTrigger>
                    <TabsTrigger value="preview">Preview</TabsTrigger>
                </TabsList>
                <TabsContent value="write" class="space-y-2">
                    <Label for="html_body" class="sr-only">Body</Label>
                    <RichTextEditor
                        id="html_body"
                        v-model="form.html_body"
                        :variables="variables"
                        :invalid="!!form.errors.html_body"
                    />
                    <InputError :message="form.errors.html_body" />
                </TabsContent>
                <TabsContent value="preview">
                    <p class="mb-2 text-sm text-muted-foreground">
                        Variables are replaced per recipient when sending.
                    </p>
                    <EmailPreview
                        title="Email preview"
                        :html="form.html_body"
                    />
                </TabsContent>
            </Tabs>

            <Card>
                <CardHeader>
                    <CardTitle>Attachments</CardTitle>
                    <CardDescription v-if="shared">
                        Not available when recipients see each other. Link a PDF
                        from the Documents library in the body instead.
                    </CardDescription>
                    <CardDescription v-else>
                        Sent as download links in the email, not as attached
                        files. With click tracking on, each download is recorded
                        as a click.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <AttachmentInput
                        v-if="!shared || email?.attachments?.length"
                        v-model:files="form.attachments"
                        v-model:removed="form.remove_attachment_ids"
                        :existing="email?.attachments ?? []"
                        :rules="attachmentRules"
                    />
                    <InputError :message="form.errors.attachments" />
                    <template v-for="(message, key) in allErrors" :key="key">
                        <InputError
                            v-if="String(key).startsWith('attachments.')"
                            :message="message"
                        />
                    </template>
                </CardContent>
            </Card>
        </div>

        <div class="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle>Recipients</CardTitle>
                    <CardDescription
                        >Pick individual contacts and/or
                        groups.</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-6">
                    <Label
                        class="flex items-center justify-between gap-4 font-normal"
                    >
                        <span>
                            Recipients see each other
                            <span class="block text-xs text-muted-foreground">
                                {{
                                    shared
                                        ? 'One email with To, CC and BCC (max 50 addresses). Not tracked per person.'
                                        : 'Off: everyone gets their own tracked email.'
                                }}
                            </span>
                        </span>
                        <Switch v-model="shared" />
                    </Label>
                    <RecipientPicker
                        v-model:contacts="selectedContacts"
                        v-model:group-ids="form.group_ids"
                        :groups="groups"
                        :id-prefix="shared ? 'to' : 'recipient'"
                        :label="shared ? 'To' : ''"
                    />
                    <template v-if="shared">
                        <Separator />
                        <RecipientPicker
                            v-model:contacts="ccContacts"
                            v-model:group-ids="form.cc_group_ids"
                            :groups="groups"
                            id-prefix="cc"
                            label="CC"
                        />
                        <Separator />
                        <RecipientPicker
                            v-model:contacts="bccContacts"
                            v-model:group-ids="form.bcc_group_ids"
                            :groups="groups"
                            id-prefix="bcc"
                            label="BCC"
                        />
                        <p class="text-xs text-muted-foreground">
                            Everyone sees the To and CC addresses; BCC stays
                            hidden. A contact picked twice is sent once, in the
                            most visible field. Unsubscribed and suppressed
                            contacts are skipped.
                        </p>
                    </template>
                    <InputError :message="allErrors.recipients" />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Options</CardTitle>
                </CardHeader>
                <CardContent class="space-y-4">
                    <Label
                        class="flex items-center justify-between gap-4 font-normal"
                    >
                        <span>
                            Marketing email
                            <span class="block text-xs text-muted-foreground">
                                {{
                                    shared
                                        ? 'Adds a line asking to reply “unsubscribe”'
                                        : 'Adds an unsubscribe link and header'
                                }}
                            </span>
                        </span>
                        <Switch v-model="form.is_marketing" />
                    </Label>
                    <Label
                        class="flex items-center justify-between gap-4 font-normal"
                    >
                        Track opens
                        <Switch
                            :model-value="form.track_opens && !shared"
                            :disabled="shared"
                            @update:model-value="form.track_opens = $event"
                        />
                    </Label>
                    <Label
                        class="flex items-center justify-between gap-4 font-normal"
                    >
                        Track link clicks
                        <Switch
                            :model-value="form.track_clicks && !shared"
                            :disabled="shared"
                            @update:model-value="form.track_clicks = $event"
                        />
                    </Label>
                    <p v-if="shared" class="text-xs text-muted-foreground">
                        Emails where recipients see each other are not tracked:
                        one shared copy can't tell who opened or clicked.
                    </p>
                    <Label
                        class="flex items-center justify-between gap-4 font-normal"
                    >
                        <span>
                            Send me a copy
                            <span class="block text-xs text-muted-foreground">
                                One untracked copy to {{ userEmail }} when it is
                                sent
                            </span>
                        </span>
                        <Switch v-model="form.send_copy" />
                    </Label>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Send</CardTitle>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div class="grid gap-2">
                        <Label for="scheduled_at"
                            >Schedule for (your local time)</Label
                        >
                        <Input
                            id="scheduled_at"
                            v-model="form.scheduled_at"
                            type="datetime-local"
                            :min="minSchedule"
                        />
                        <InputError :message="form.errors.scheduled_at" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <Button
                            type="button"
                            :disabled="form.processing"
                            @click="submit('send')"
                        >
                            <Spinner v-if="pending === 'send'" />
                            <Send v-else />
                            Send now
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing || !form.scheduled_at"
                            @click="submit('schedule')"
                        >
                            <Spinner v-if="pending === 'schedule'" />
                            <CalendarClock v-else />
                            Schedule
                        </Button>
                        <Button
                            type="submit"
                            variant="ghost"
                            :disabled="form.processing"
                        >
                            <Spinner v-if="pending === 'draft'" />
                            <Save v-else />
                            Save draft
                        </Button>
                        <Button v-if="email" variant="link" as-child>
                            <Link :href="show(email)">Cancel</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    </form>
</template>
