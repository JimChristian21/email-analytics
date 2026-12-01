<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { PlugZap, Send } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    edit,
    testConnection,
    testEmail,
    update,
} from '@/routes/mail-settings';
import type { Option } from '@/types';

type Provider = 'smtp' | 'resend';

type Props = {
    settings: {
        configured: boolean;
        provider: Provider;
        credentials: {
            host?: string;
            port?: number;
            scheme?: 'smtp' | 'smtps';
            username?: string | null;
            password_set?: boolean;
            api_key_set?: boolean;
        };
        from_name: string;
        from_email: string;
        reply_to: string | null;
        track_opens: boolean;
        track_clicks: boolean;
        rate_limit_per_minute: number;
        webhook_secret_set: boolean;
    };
    providers: Option<Provider>[];
    webhookUrl: string | null;
};

const props = defineProps<Props>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Mail settings', href: edit() }] },
});

const form = useForm({
    provider: props.settings.provider,
    host: props.settings.credentials.host ?? '',
    port: props.settings.credentials.port ?? 587,
    scheme: props.settings.credentials.scheme ?? 'smtp',
    username: props.settings.credentials.username ?? '',
    password: '',
    api_key: '',
    from_name: props.settings.from_name,
    from_email: props.settings.from_email,
    reply_to: props.settings.reply_to ?? '',
    track_opens: props.settings.track_opens,
    track_clicks: props.settings.track_clicks,
    rate_limit_per_minute: props.settings.rate_limit_per_minute,
    webhook_secret: '',
});

const schemes: Option<'smtp' | 'smtps'>[] = [
    { value: 'smtp', label: 'STARTTLS / none (usually port 587 or 25)' },
    { value: 'smtps', label: 'SSL/TLS (usually port 465)' },
];

const testing = ref<'connection' | 'email' | null>(null);

function submit(): void {
    form.submit(update(), {
        preserveScroll: true,
        onSuccess: () => form.reset('password', 'api_key', 'webhook_secret'),
    });
}

function runTest(kind: 'connection' | 'email'): void {
    router.visit(kind === 'connection' ? testConnection() : testEmail(), {
        preserveScroll: true,
        onStart: () => (testing.value = kind),
        onFinish: () => (testing.value = null),
    });
}
</script>

<template>
    <Head title="Mail settings" />

    <h1 class="sr-only">Mail settings</h1>

    <form class="space-y-8" @submit.prevent="submit">
        <section class="space-y-6">
            <Heading
                variant="small"
                title="Provider"
                description="How emails are sent. Credentials are stored encrypted and never shown again."
            />

            <Alert v-if="!settings.configured">
                <AlertDescription>
                    Nothing saved yet — the default mailer from your
                    <code>.env</code> is used until you save these settings.
                </AlertDescription>
            </Alert>

            <div class="grid gap-2">
                <Label for="provider">Provider</Label>
                <NativeSelect
                    id="provider"
                    v-model="form.provider"
                    :options="providers"
                />
                <InputError :message="form.errors.provider" />
            </div>

            <template v-if="form.provider === 'smtp'">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="host">Host</Label>
                        <Input
                            id="host"
                            v-model="form.host"
                            placeholder="smtp.example.com"
                        />
                        <InputError :message="form.errors.host" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="port">Port</Label>
                        <Input
                            id="port"
                            v-model.number="form.port"
                            type="number"
                            min="1"
                            max="65535"
                        />
                        <InputError :message="form.errors.port" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="scheme">Encryption</Label>
                    <NativeSelect
                        id="scheme"
                        v-model="form.scheme"
                        :options="schemes"
                    />
                    <InputError :message="form.errors.scheme" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="username">Username</Label>
                        <Input
                            id="username"
                            v-model="form.username"
                            autocomplete="off"
                        />
                        <InputError :message="form.errors.username" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password">Password</Label>
                        <PasswordInput
                            id="password"
                            v-model="form.password"
                            autocomplete="new-password"
                            :placeholder="
                                settings.credentials.password_set
                                    ? 'Saved — leave blank to keep'
                                    : ''
                            "
                        />
                        <InputError :message="form.errors.password" />
                    </div>
                </div>
            </template>

            <div v-else class="grid gap-2">
                <Label for="api_key">Resend API key</Label>
                <PasswordInput
                    id="api_key"
                    v-model="form.api_key"
                    autocomplete="off"
                    :placeholder="
                        settings.credentials.api_key_set
                            ? 'Saved — leave blank to keep'
                            : 're_…'
                    "
                />
                <InputError :message="form.errors.api_key" />
            </div>
        </section>

        <Separator />

        <section class="space-y-6">
            <Heading variant="small" title="Sender" />
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="from_name">Sender name</Label>
                    <Input id="from_name" v-model="form.from_name" required />
                    <InputError :message="form.errors.from_name" />
                </div>
                <div class="grid gap-2">
                    <Label for="from_email">Sender email</Label>
                    <Input
                        id="from_email"
                        v-model="form.from_email"
                        type="email"
                        required
                    />
                    <InputError :message="form.errors.from_email" />
                </div>
            </div>
            <div class="grid gap-2">
                <Label for="reply_to">Reply-to email (optional)</Label>
                <Input id="reply_to" v-model="form.reply_to" type="email" />
                <InputError :message="form.errors.reply_to" />
            </div>
        </section>

        <Separator />

        <section class="space-y-6">
            <Heading
                variant="small"
                title="Tracking & sending"
                description="Defaults for new emails. Opens are estimates: privacy proxies and image blocking affect them."
            />
            <Label class="flex items-center justify-between gap-4 font-normal">
                Track opens by default
                <Switch v-model="form.track_opens" />
            </Label>
            <Label class="flex items-center justify-between gap-4 font-normal">
                Track link clicks by default
                <Switch v-model="form.track_clicks" />
            </Label>
            <div class="grid gap-2">
                <Label for="rate_limit"
                    >Sending rate limit (emails per minute)</Label
                >
                <Input
                    id="rate_limit"
                    v-model.number="form.rate_limit_per_minute"
                    type="number"
                    min="1"
                    max="1000"
                    class="max-w-40"
                />
                <InputError :message="form.errors.rate_limit_per_minute" />
            </div>
        </section>

        <Separator />

        <section class="space-y-6">
            <Heading
                variant="small"
                title="Resend webhooks"
                description="Delivery and bounce status is only confirmed through webhooks. In Resend, add a webhook for email.delivered, email.bounced, email.complained and email.failed."
            />
            <div v-if="webhookUrl" class="grid gap-2">
                <Label for="webhook_url">Webhook endpoint</Label>
                <Input id="webhook_url" :model-value="webhookUrl" readonly />
            </div>
            <div class="grid gap-2">
                <Label for="webhook_secret">Signing secret</Label>
                <PasswordInput
                    id="webhook_secret"
                    v-model="form.webhook_secret"
                    autocomplete="off"
                    :placeholder="
                        settings.webhook_secret_set
                            ? 'Saved — leave blank to keep'
                            : 'whsec_…'
                    "
                />
                <InputError :message="form.errors.webhook_secret" />
            </div>
        </section>

        <div class="flex flex-wrap gap-2">
            <Button type="submit" :disabled="form.processing">
                <Spinner v-if="form.processing" />
                Save settings
            </Button>
            <Button
                type="button"
                variant="outline"
                :disabled="testing !== null || !settings.configured"
                @click="runTest('connection')"
            >
                <Spinner v-if="testing === 'connection'" />
                <PlugZap v-else />
                Test connection
            </Button>
            <Button
                type="button"
                variant="outline"
                :disabled="testing !== null"
                @click="runTest('email')"
            >
                <Spinner v-if="testing === 'email'" />
                <Send v-else />
                Send test email to me
            </Button>
        </div>
    </form>
</template>
