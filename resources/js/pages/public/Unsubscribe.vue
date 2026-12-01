<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { MailX } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/unsubscribe';

const props = defineProps<{
    token: string;
    email: string;
    unsubscribed: boolean;
}>();

const form = useForm({});

function confirm(): void {
    form.submit(store(props.token), { preserveScroll: true });
}
</script>

<template>
    <Head title="Unsubscribe" />

    <main class="flex min-h-svh items-center justify-center bg-muted/40 p-6">
        <Card class="w-full max-w-md text-center">
            <CardHeader>
                <MailX
                    class="mx-auto size-8 text-muted-foreground"
                    aria-hidden="true"
                />
                <CardTitle class="text-xl">
                    {{ unsubscribed ? 'You are unsubscribed' : 'Unsubscribe' }}
                </CardTitle>
                <CardDescription>
                    <template v-if="unsubscribed">
                        {{ email }} will no longer receive these emails.
                    </template>
                    <template v-else>
                        Stop receiving emails at {{ email }}?
                    </template>
                </CardDescription>
            </CardHeader>
            <CardContent v-if="!unsubscribed">
                <Button
                    class="w-full"
                    :disabled="form.processing"
                    @click="confirm"
                >
                    <Spinner v-if="form.processing" />
                    Unsubscribe
                </Button>
            </CardContent>
        </Card>
    </main>
</template>
