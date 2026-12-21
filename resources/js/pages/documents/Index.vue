<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Code,
    ExternalLink,
    FolderOpen,
    Link as LinkIcon,
    Pencil,
    Share2,
    Trash2,
    Upload,
} from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import DataPagination from '@/components/DataPagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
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
import { useConfirm } from '@/composables/useConfirm';
import { useSort } from '@/composables/useSort';
import {
    formatBytes,
    formatDate,
    formatDateTime,
    formatNumber,
} from '@/lib/format';
import { destroy, index, store, update } from '@/routes/documents';
import type { Document, Paginated, SortState } from '@/types';

const props = defineProps<{
    documents: Paginated<Document>;
    sort: SortState;
    maxFileKb: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Documents', href: index() }],
    },
});

const { confirm } = useConfirm();
const { direction, toggle } = useSort(() => props.sort, {
    descFirst: ['emails', 'views', 'recipients', 'share_opens'],
});

const uploadOpen = ref(false);
const uploadForm = useForm<{ name: string; file: File | null }>({
    name: '',
    file: null,
});
const fileError = ref<string | null>(null);

function openUpload(): void {
    uploadForm.reset();
    uploadForm.clearErrors();
    fileError.value = null;
    uploadOpen.value = true;
}

function onFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    fileError.value = null;

    if (file && !file.name.toLowerCase().endsWith('.pdf')) {
        fileError.value = 'Only PDF files can be uploaded.';
    } else if (file && file.size > props.maxFileKb * 1024) {
        fileError.value = `The file may not be larger than ${formatBytes(props.maxFileKb * 1024)}.`;
    }

    uploadForm.file = fileError.value ? null : file;

    if (file && !uploadForm.name) {
        uploadForm.name = file.name.replace(/\.pdf$/i, '');
    }
}

function upload(): void {
    uploadForm.post(store().url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadOpen.value = false;
            uploadForm.reset();
        },
    });
}

const renaming = ref<Document | null>(null);
const renameForm = useForm({ name: '' });

function openRename(document: Document): void {
    renaming.value = document;
    renameForm.clearErrors();
    renameForm.name = document.name;
}

function rename(): void {
    if (!renaming.value) {
        return;
    }

    renameForm.submit(update(renaming.value), {
        preserveScroll: true,
        onSuccess: () => {
            renaming.value = null;
        },
    });
}

async function remove(document: Document): Promise<void> {
    const confirmed = await confirm({
        title: `Delete "${document.name}"?`,
        description:
            'The file is deleted and links to it in emails already sent will stop opening. Its view history is kept.',
        confirmText: 'Delete',
        destructive: true,
    });

    if (confirmed) {
        router.visit(destroy(document), { preserveScroll: true });
    }
}

function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

async function copy(text: string, what: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        toast.success(`${what} copied.`);
    } catch {
        toast.error('Could not copy. Select and copy the link manually.');
    }
}

function copyLink(document: Document): Promise<void> {
    return copy(document.url, 'Link');
}

function copyShareLink(document: Document): Promise<void> {
    return copy(document.share_url, 'Share link');
}

function copyHtml(document: Document): Promise<void> {
    return copy(
        `<a href="${escapeHtml(document.url)}">${escapeHtml(document.name)}</a>`,
        'HTML link',
    );
}
</script>

<template>
    <Head title="Documents" />

    <PageHeader
        title="Documents"
        description="Upload a PDF once, then paste its link into any template or email. Each recipient's click is tracked and the PDF opens in their browser."
    >
        <Button @click="openUpload"><Upload /> Upload PDF</Button>
    </PageHeader>

    <EmptyState
        v-if="documents.data.length === 0"
        :icon="FolderOpen"
        title="No documents yet"
        description="Upload a PDF to get a trackable link for your emails."
    />

    <div v-else class="rounded-md border">
        <Table>
            <TableHeader>
                <TableRow>
                    <SortableHead
                        label="Document"
                        :direction="direction('name')"
                        @toggle="toggle('name')"
                    />
                    <SortableHead
                        label="Emails"
                        align="right"
                        class="hidden text-right md:table-cell"
                        :direction="direction('emails')"
                        @toggle="toggle('emails')"
                    />
                    <SortableHead
                        label="Email views"
                        align="right"
                        class="text-right"
                        :direction="direction('views')"
                        @toggle="toggle('views')"
                    />
                    <SortableHead
                        label="Recipients"
                        align="right"
                        class="text-right"
                        :direction="direction('recipients')"
                        @toggle="toggle('recipients')"
                    />
                    <SortableHead
                        label="Share opens"
                        align="right"
                        class="text-right"
                        :direction="direction('share_opens')"
                        @toggle="toggle('share_opens')"
                    />
                    <TableHead class="w-48"
                        ><span class="sr-only">Actions</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="document in documents.data" :key="document.id">
                    <TableCell>
                        <p class="font-medium">{{ document.name }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ document.original_name }} ·
                            {{ formatBytes(document.size) }} · uploaded
                            {{ formatDate(document.created_at) }}
                        </p>
                    </TableCell>
                    <TableCell
                        class="hidden text-right tabular-nums md:table-cell"
                        >{{
                            formatNumber(document.emails_count ?? 0)
                        }}</TableCell
                    >
                    <TableCell class="text-right tabular-nums">{{
                        formatNumber(document.views_count ?? 0)
                    }}</TableCell>
                    <TableCell class="text-right tabular-nums">{{
                        formatNumber(document.viewers_count ?? 0)
                    }}</TableCell>
                    <TableCell class="text-right">
                        <p class="tabular-nums">
                            {{ formatNumber(document.share_opens_count ?? 0) }}
                        </p>
                        <p
                            v-if="document.last_share_open_at"
                            class="text-xs text-muted-foreground"
                        >
                            last
                            {{ formatDateTime(document.last_share_open_at) }}
                        </p>
                    </TableCell>
                    <TableCell>
                        <div class="flex justify-end gap-1">
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Copy share link to ${document.name}`"
                                title="Copy share link (counts every open; for WhatsApp, website, etc.)"
                                @click="copyShareLink(document)"
                            >
                                <Share2 />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Copy link to ${document.name}`"
                                title="Copy email link (tracked per recipient when sent in an email)"
                                @click="copyLink(document)"
                            >
                                <LinkIcon />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Copy HTML link to ${document.name}`"
                                title="Copy as HTML link (for the HTML editor)"
                                @click="copyHtml(document)"
                            >
                                <Code />
                            </Button>
                            <Button
                                as="a"
                                variant="ghost"
                                size="icon-sm"
                                :href="document.url"
                                target="_blank"
                                rel="noopener"
                                :aria-label="`Open ${document.name}`"
                                title="Open (not tracked)"
                            >
                                <ExternalLink />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Rename ${document.name}`"
                                title="Rename"
                                @click="openRename(document)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Delete ${document.name}`"
                                title="Delete"
                                @click="remove(document)"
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
        :from="documents.meta.from"
        :to="documents.meta.to"
        :total="documents.meta.total"
        :links="documents.meta.links"
    />

    <p class="text-xs text-muted-foreground">
        Views are counted when a recipient clicks the link in an email sent with
        click tracking on. Opening the link directly (for example from this page
        or a forwarded copy of the link) is not counted.
    </p>

    <Dialog v-model:open="uploadOpen">
        <DialogContent>
            <form class="space-y-6" @submit.prevent="upload">
                <DialogHeader>
                    <DialogTitle>Upload PDF</DialogTitle>
                    <DialogDescription>
                        PDF only, up to
                        {{ formatBytes(maxFileKb * 1024) }}.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="document-file">File</Label>
                    <Input
                        id="document-file"
                        type="file"
                        accept=".pdf,application/pdf"
                        required
                        @change="onFile"
                    />
                    <InputError
                        :message="fileError ?? uploadForm.errors.file"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="document-name">Name</Label>
                    <Input
                        id="document-name"
                        v-model="uploadForm.name"
                        maxlength="150"
                        required
                    />
                    <p class="text-xs text-muted-foreground">
                        Shown to you in reports, and as the link text when you
                        copy it as HTML.
                    </p>
                    <InputError :message="uploadForm.errors.name" />
                </div>
                <DialogFooter>
                    <Button
                        type="submit"
                        :disabled="uploadForm.processing || !uploadForm.file"
                    >
                        <Spinner v-if="uploadForm.processing" />
                        Upload
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="renaming !== null"
        @update:open="(value) => !value && (renaming = null)"
    >
        <DialogContent>
            <form class="space-y-6" @submit.prevent="rename">
                <DialogHeader>
                    <DialogTitle>Rename document</DialogTitle>
                    <DialogDescription>
                        The link stays the same, so emails already sent keep
                        working.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="rename-name">Name</Label>
                    <Input
                        id="rename-name"
                        v-model="renameForm.name"
                        maxlength="150"
                        required
                    />
                    <InputError :message="renameForm.errors.name" />
                </div>
                <DialogFooter>
                    <Button type="submit" :disabled="renameForm.processing">
                        <Spinner v-if="renameForm.processing" />
                        Save
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
