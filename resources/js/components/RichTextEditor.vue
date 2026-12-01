<script setup lang="ts">
import {
    Bold,
    Code,
    Heading2,
    Heading3,
    Italic,
    Link as LinkIcon,
    List,
    ListOrdered,
    Quote,
    Redo,
    Strikethrough,
    Underline,
    Undo,
} from '@lucide/vue';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import type { Component } from 'vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import { cn } from '@/lib/utils';

const props = defineProps<{
    id?: string;
    variables?: string[];
    invalid?: boolean;
}>();

const model = defineModel<string>({ required: true });

type Mode = 'visual' | 'html';
const mode = ref<Mode>('visual');
const { confirm } = useConfirm();

const editor = useEditor({
    content: model.value,
    extensions: [
        StarterKit.configure({
            heading: { levels: [1, 2, 3] },
            link: {
                openOnClick: false,
                autolink: true,
                protocols: ['http', 'https', 'mailto'],
                HTMLAttributes: { rel: 'noopener noreferrer' },
            },
        }),
    ],
    editorProps: {
        attributes: {
            class: 'rich-text min-h-72 px-3 py-2 text-sm focus:outline-none',
            ...(props.id ? { id: props.id } : {}),
            'aria-label': 'Email body',
        },
    },
    onUpdate: ({ editor: instance }) => {
        model.value = instance.getHTML();
    },
});

// Keep the editor in sync when the value changes from outside (e.g. template picked).
watch(model, (value) => {
    if (
        editor.value &&
        mode.value === 'visual' &&
        value !== editor.value.getHTML()
    ) {
        editor.value.commands.setContent(value, { emitUpdate: false });
    }
});

onBeforeUnmount(() => editor.value?.destroy());

async function switchMode(next: Mode): Promise<void> {
    if (next === mode.value) {
        return;
    }

    if (next === 'visual') {
        const confirmed = await confirm({
            title: 'Switch to the visual editor?',
            description:
                'The visual editor only supports basic formatting. Custom HTML layouts, tables and inline styles may be simplified.',
            confirmText: 'Switch',
        });

        if (!confirmed) {
            return;
        }

        editor.value?.commands.setContent(model.value, { emitUpdate: true });
    }

    mode.value = next;
}

const linkOpen = ref(false);
const linkUrl = ref('');

watch(linkOpen, (open) => {
    if (open) {
        linkUrl.value =
            (editor.value?.getAttributes('link').href as string | undefined) ??
            'https://';
    }
});

function applyLink(): void {
    const url = linkUrl.value.trim();
    const chain = editor.value?.chain().focus().extendMarkRange('link');

    if (url === '' || url === 'https://') {
        chain?.unsetLink().run();
    } else {
        chain?.setLink({ href: url }).run();
    }

    linkOpen.value = false;
}

function insertVariable(name: string): void {
    const token = `{{${name}}}`;

    if (mode.value === 'visual') {
        editor.value?.chain().focus().insertContent(token).run();
    } else {
        model.value += token;
    }
}

type ToolbarAction = {
    label: string;
    icon: Component;
    run: () => void;
    active?: () => boolean;
};

const actions: ToolbarAction[] = [
    {
        label: 'Bold',
        icon: Bold,
        run: () => editor.value?.chain().focus().toggleBold().run(),
        active: () => !!editor.value?.isActive('bold'),
    },
    {
        label: 'Italic',
        icon: Italic,
        run: () => editor.value?.chain().focus().toggleItalic().run(),
        active: () => !!editor.value?.isActive('italic'),
    },
    {
        label: 'Underline',
        icon: Underline,
        run: () => editor.value?.chain().focus().toggleUnderline().run(),
        active: () => !!editor.value?.isActive('underline'),
    },
    {
        label: 'Strikethrough',
        icon: Strikethrough,
        run: () => editor.value?.chain().focus().toggleStrike().run(),
        active: () => !!editor.value?.isActive('strike'),
    },
    {
        label: 'Heading 2',
        icon: Heading2,
        run: () =>
            editor.value?.chain().focus().toggleHeading({ level: 2 }).run(),
        active: () => !!editor.value?.isActive('heading', { level: 2 }),
    },
    {
        label: 'Heading 3',
        icon: Heading3,
        run: () =>
            editor.value?.chain().focus().toggleHeading({ level: 3 }).run(),
        active: () => !!editor.value?.isActive('heading', { level: 3 }),
    },
    {
        label: 'Bullet list',
        icon: List,
        run: () => editor.value?.chain().focus().toggleBulletList().run(),
        active: () => !!editor.value?.isActive('bulletList'),
    },
    {
        label: 'Numbered list',
        icon: ListOrdered,
        run: () => editor.value?.chain().focus().toggleOrderedList().run(),
        active: () => !!editor.value?.isActive('orderedList'),
    },
    {
        label: 'Quote',
        icon: Quote,
        run: () => editor.value?.chain().focus().toggleBlockquote().run(),
        active: () => !!editor.value?.isActive('blockquote'),
    },
    {
        label: 'Code',
        icon: Code,
        run: () => editor.value?.chain().focus().toggleCode().run(),
        active: () => !!editor.value?.isActive('code'),
    },
    {
        label: 'Undo',
        icon: Undo,
        run: () => editor.value?.chain().focus().undo().run(),
    },
    {
        label: 'Redo',
        icon: Redo,
        run: () => editor.value?.chain().focus().redo().run(),
    },
];
</script>

<template>
    <div
        :class="
            cn(
                'overflow-hidden rounded-md border border-input shadow-xs',
                invalid && 'border-destructive',
            )
        "
    >
        <div
            class="flex flex-wrap items-center gap-1 border-b bg-muted/40 p-1"
            role="toolbar"
            aria-label="Formatting"
        >
            <template v-if="mode === 'visual'">
                <Button
                    v-for="action in actions"
                    :key="action.label"
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :class="action.active?.() && 'bg-accent'"
                    :aria-label="action.label"
                    :aria-pressed="action.active ? action.active() : undefined"
                    :title="action.label"
                    @click="action.run"
                >
                    <component :is="action.icon" />
                </Button>
                <Popover v-model:open="linkOpen">
                    <PopoverTrigger as-child>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :class="editor?.isActive('link') && 'bg-accent'"
                            aria-label="Link"
                            title="Link"
                        >
                            <LinkIcon />
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent class="w-80">
                        <form class="flex gap-2" @submit.prevent="applyLink">
                            <Input
                                v-model="linkUrl"
                                type="url"
                                placeholder="https://example.com"
                                aria-label="Link URL"
                            />
                            <Button type="submit" size="sm">Apply</Button>
                        </form>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Leave empty to remove the link.
                        </p>
                    </PopoverContent>
                </Popover>
            </template>

            <div class="ml-auto flex items-center gap-1">
                <DropdownMenu v-if="variables?.length">
                    <DropdownMenuTrigger as-child>
                        <Button type="button" variant="ghost" size="sm">
                            Insert variable
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem
                            v-for="variable in variables"
                            :key="variable"
                            @select="insertVariable(variable)"
                        >
                            <code v-text="`{{${variable}}}`" />
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <div class="flex rounded-md border bg-background p-0.5">
                    <Button
                        type="button"
                        size="sm"
                        class="h-7"
                        :variant="mode === 'visual' ? 'secondary' : 'ghost'"
                        :aria-pressed="mode === 'visual'"
                        @click="switchMode('visual')"
                    >
                        Visual
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        class="h-7"
                        :variant="mode === 'html' ? 'secondary' : 'ghost'"
                        :aria-pressed="mode === 'html'"
                        @click="switchMode('html')"
                    >
                        HTML
                    </Button>
                </div>
            </div>
        </div>

        <EditorContent v-show="mode === 'visual'" :editor="editor" />
        <Textarea
            v-if="mode === 'html'"
            :id="id"
            v-model="model"
            class="min-h-72 rounded-none border-0 font-mono text-xs shadow-none focus-visible:ring-0"
            spellcheck="false"
            aria-label="Email HTML source"
        />
    </div>
</template>
