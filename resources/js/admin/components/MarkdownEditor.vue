<script setup lang="ts">
/**
 * Visual editor (Tiptap) that reads and writes Markdown: whoever edits sees
 * the formatting (headings, bold, lists, links, images) instead of Markdown
 * marks, but v-model is still the Markdown that gets saved and rendered on
 * the server. It only offers what Markdown can hold (no colours, underline
 * or font sizes), so what you see is what is published. "Ver Markdown"
 * switches to the raw text for whoever wants it.
 *
 * The editing area uses the public page's .component-prose style.
 *
 * "Insertar imagen" (only with uploadUrl) uploads a picked image and inserts
 * it at the cursor.
 */
import { Image } from '@tiptap/extension-image';
import { Markdown } from '@tiptap/markdown';
import { StarterKit } from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import type { ChainedCommands } from '@tiptap/vue-3';
import axios from 'axios';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import { useTrans } from '@/admin/lib/i18n';

type HeadingLevel = 1 | 2 | 3 | 4;

const content = defineModel<string | null>({ default: '' });
const props = withDefaults(defineProps<{
    /** Without uploadUrl there is no "Insertar imagen" button (e.g. the data policy). */
    uploadUrl?: string;
    error?: string;
    label?: string | null;
    /** The level the "Título" button applies: component pages use ###, the policy ##. */
    headingLevel?: HeadingLevel;
}>(), { label: null, headingLevel: 3 });

const __ = useTrans();
const raw = ref(false); // showing the Markdown text instead of the visual editor
const uploading = ref<number | null>(null); // upload percentage while an image uploads
const uploadError = ref('');
const imageInput = ref<HTMLInputElement | null>(null);
const linkOpen = ref(false);
const linkUrl = ref('');
const linkInput = ref<HTMLInputElement | null>(null);
let lastEmitted = content.value ?? '';

const editor = useEditor({
    content: content.value ?? '',
    contentType: 'markdown',
    extensions: [
        // Only what Markdown can store and the public page styles.
        StarterKit.configure({
            heading: { levels: [1, 2, 3, 4] },
            underline: false,
            strike: false,
            code: false,
            codeBlock: false,
            blockquote: false,
            horizontalRule: false,
            link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
        }),
        Image,
        Markdown,
    ],
    editorProps: {
        attributes: { class: 'component-prose min-h-[22rem] px-6 py-5 focus:outline-none', 'aria-label': props.label ?? __('Contenido') },
    },
    onUpdate: ({ editor: current }) => {
        lastEmitted = current.getMarkdown();
        content.value = lastEmitted;
    },
});

// Outside changes (e.g. the form being reset) go into the editor.
watch(content, (value) => {
    if (!editor.value || raw.value || (value ?? '') === lastEmitted) {
        return;
    }

    lastEmitted = value ?? '';
    editor.value.commands.setContent(lastEmitted, { contentType: 'markdown', emitUpdate: false });
});

onBeforeUnmount(() => editor.value?.destroy());

function toggleRaw(): void {
    if (raw.value) {
        lastEmitted = content.value ?? '';
        editor.value?.commands.setContent(lastEmitted, { contentType: 'markdown', emitUpdate: false });
    }

    raw.value = !raw.value;
}

const active = (name: string, attrs?: Record<string, unknown>): boolean => editor.value?.isActive(name, attrs) ?? false;
const run = (fn: (chain: ChainedCommands) => ChainedCommands): void => {
    if (editor.value) {
        fn(editor.value.chain().focus()).run();
    }
};

const tools: { label: () => string; text?: string; icon?: string; class?: string; active: () => boolean; action: () => void }[] = [
    { label: () => __('Título'), text: 'T', active: () => active('heading', { level: props.headingLevel }), action: () => run((c) => c.toggleHeading({ level: props.headingLevel })) },
    { label: () => __('Negrita'), text: 'B', class: 'font-bold', active: () => active('bold'), action: () => run((c) => c.toggleBold()) },
    { label: () => __('Cursiva'), text: 'I', class: 'italic font-serif', active: () => active('italic'), action: () => run((c) => c.toggleItalic()) },
    { label: () => __('Lista con viñetas'), icon: 'list', active: () => active('bulletList'), action: () => run((c) => c.toggleBulletList()) },
    { label: () => __('Lista numerada'), text: '1.', active: () => active('orderedList'), action: () => run((c) => c.toggleOrderedList()) },
];

async function openLink(): Promise<void> {
    linkUrl.value = (editor.value?.getAttributes('link').href as string | undefined) ?? '';
    linkOpen.value = true;
    await nextTick();
    linkInput.value?.focus();
}

function applyLink(): void {
    const url = linkUrl.value.trim();
    run((c) => (url ? c.extendMarkRange('link').setLink({ href: url }) : c.extendMarkRange('link').unsetLink()));
    linkOpen.value = false;
}

function pickImage(): void {
    uploadError.value = '';
    imageInput.value?.click();
}

async function uploadImage(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file || !props.uploadUrl) {
        return;
    }

    const data = new FormData();
    data.append('image', file);
    uploading.value = 0;

    try {
        const response = await axios.post<{ url: string; markdown: string }>(props.uploadUrl, data, {
            headers: { Accept: 'application/json' },
            onUploadProgress: (p) => {
                if (p.total) {
                    uploading.value = Math.round((p.loaded / p.total) * 100);
                }
            },
        });
        uploading.value = null;
        // "![alt](url)": the alt text comes from the file name.
        const alt = /^!\[(.*)\]\(/.exec(response.data.markdown)?.[1] ?? '';

        if (raw.value) {
            toggleRaw();
        }

        run((c) => c.setImage({ src: response.data.url, alt }));
    } catch (e) {
        uploading.value = null;
        const errors = (e as { response?: { data?: { errors?: { image?: string[] } } } }).response?.data?.errors;
        uploadError.value = errors?.image?.[0] ?? __('No se pudo subir la imagen. Inténtalo de nuevo.');
    }
}
</script>

<template>
    <div>
        <InputLabel for="content" :value="label ?? __('Contenido completo de la página')" />

        <div :class="['mt-1 overflow-hidden rounded-xl border bg-white', error ? 'border-red-300' : 'border-slate-200 focus-within:border-emerald-400']">
            <!-- Toolbar -->
            <div class="flex flex-wrap items-center gap-1 border-b border-slate-100 bg-slate-50 px-2 py-1.5" role="toolbar" :aria-label="__('Formato')">
                <template v-if="!raw && editor">
                    <button v-for="tool in tools" :key="tool.label()" type="button" :title="tool.label()" :aria-label="tool.label()" :aria-pressed="tool.active() ? 'true' : 'false'"
                            :class="['inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-sm transition', tool.active() ? 'bg-emerald-100 text-emerald-800' : 'text-slate-600 hover:bg-white hover:text-slate-900', tool.class]"
                            @click="tool.action()">
                        <AdminIcon v-if="tool.icon" :name="tool.icon" class="h-4 w-4" />
                        <template v-else>{{ tool.text }}</template>
                    </button>
                    <button type="button" :title="__('Enlace')" :aria-label="__('Enlace')" :aria-pressed="active('link') ? 'true' : 'false'"
                            :class="['inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 transition', active('link') ? 'bg-emerald-100 text-emerald-800' : 'text-slate-600 hover:bg-white hover:text-slate-900']"
                            @click="openLink">
                        <AdminIcon name="link" class="h-4 w-4" />
                    </button>
                    <template v-if="uploadUrl">
                        <input ref="imageInput" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" tabindex="-1" @change="uploadImage">
                        <button type="button" class="inline-flex h-8 items-center gap-1.5 rounded-md px-2 text-sm text-slate-600 transition hover:bg-white hover:text-slate-900 disabled:opacity-60" :disabled="uploading !== null" @click="pickImage">
                            <AdminIcon name="photo" class="h-4 w-4" />
                            <span v-if="uploading === null">{{ __('Insertar imagen') }}</span>
                            <span v-else>{{ __('Subiendo…') + ' ' + uploading + '%' }}</span>
                        </button>
                    </template>
                    <span class="mx-1 h-5 w-px bg-slate-200" aria-hidden="true"></span>
                    <button type="button" :title="__('Deshacer')" :aria-label="__('Deshacer')" class="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-slate-600 transition hover:bg-white disabled:opacity-40" :disabled="!editor.can().undo()" @click="run((c) => c.undo())">↶</button>
                    <button type="button" :title="__('Rehacer')" :aria-label="__('Rehacer')" class="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-slate-600 transition hover:bg-white disabled:opacity-40" :disabled="!editor.can().redo()" @click="run((c) => c.redo())">↷</button>
                </template>
                <button type="button" class="ml-auto rounded-md px-2 py-1 text-xs font-semibold text-slate-500 transition hover:bg-white hover:text-slate-800" :aria-pressed="raw ? 'true' : 'false'" @click="toggleRaw">
                    {{ raw ? __('Volver al editor visual') : __('Ver Markdown') }}
                </button>
            </div>

            <!-- Link URL, inline instead of a browser prompt -->
            <form v-if="linkOpen && !raw" class="flex items-center gap-2 border-b border-slate-100 bg-white px-3 py-2" @submit.prevent="applyLink">
                <label for="editor-link" class="text-xs font-semibold text-slate-500">{{ __('Dirección del enlace') }}</label>
                <input id="editor-link" ref="linkInput" v-model="linkUrl" type="url" placeholder="https://…" class="field-input !py-1.5 flex-1 text-sm" @keydown.esc.prevent="linkOpen = false">
                <button type="submit" class="btn-primary !px-3 !py-1.5 text-sm">{{ __('Aplicar') }}</button>
                <button type="button" class="btn-secondary !px-3 !py-1.5 text-sm" @click="linkOpen = false">{{ __('Cancelar') }}</button>
            </form>

            <EditorContent v-show="!raw" :editor="editor" />
            <textarea v-if="raw" id="content" v-model="content" name="content" rows="16" class="block w-full border-0 px-4 py-3 font-mono text-xs focus:ring-0"></textarea>
        </div>

        <p v-if="uploadError" class="mt-2 text-sm text-red-600" role="alert">{{ uploadError }}</p>
        <InputError :message="error" class="mt-2" />
        <p class="mt-2 text-xs text-slate-500">{{ __('Se ve igual que en la página pública. Para pegar texto sin formato usa Ctrl+Shift+V.') }}</p>
    </div>
</template>
