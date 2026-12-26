<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store, update, uploadImage } from '@/actions/App/Http/Controllers/HelpArticleController';
import BackLink from '@/admin/components/BackLink.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import MarkdownEditor from '@/admin/components/MarkdownEditor.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { slugPreview } from '@/admin/lib/slug';

// New article (article = null) or editing one. Its address in Financiero
// (slug) is generated from the title when creating and never changes.
const props = defineProps<{
    article: { id: number; slug: string; title: string; content: string | null; published: boolean } | null;
    module: { id: number; name: string };
    modules: { id: number; name: string }[];
}>();

const form = useForm({
    help_module_id: props.module.id,
    title: props.article?.title ?? '',
    content: props.article?.content ?? '',
    published: props.article?.published ?? false,
});

function submit(): void {
    if (props.article) {
        form.put(update.url(props.article.slug));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="article ? __('Editar artículo') : __('Nuevo artículo')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url(module.id)" />

            <div class="card">
                <form method="POST" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="help_module_id" :value="__('Módulo')" />
                            <select id="help_module_id" v-model="form.help_module_id" name="help_module_id" class="field-input mt-1" required>
                                <option value="" disabled>{{ __('Elige un módulo') }}</option>
                                <option v-for="option in modules" :key="option.id" :value="option.id">{{ option.name }}</option>
                            </select>
                            <InputError :message="form.errors.help_module_id" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="title" :value="__('Título')" />
                            <TextInput id="title" v-model="form.title" name="title" type="text" class="mt-1 block w-full" required />
                            <InputError :message="form.errors.title" class="mt-2" />

                            <p v-if="article" class="mt-2 text-sm text-slate-500">
                                {{ __('Dirección en financiero:') }}
                                <span class="font-medium text-slate-700">/principal/ayuda/{{ article.slug }}</span>
                            </p>
                            <p v-else class="mt-2 text-sm text-slate-500">
                                {{ __('Dirección en financiero:') }}
                                <span class="font-medium text-slate-700">/principal/ayuda/<span>{{ slugPreview(form.title) || '…' }}</span></span>.
                                {{ __('Se crea a partir del título y no cambia después.') }}
                            </p>
                        </div>

                        <MarkdownEditor v-model="form.content" :upload-url="uploadImage.url()" :error="form.errors.content" />

                        <div class="flex items-center">
                            <Checkbox id="published" v-model="form.published" name="published" value="1" />
                            <label for="published" class="ms-2 text-sm text-slate-600">{{ __('Publicado (visible en financiero)') }}</label>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ article ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
