<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store, update } from '@/actions/App/Http/Controllers/InterestLinkController';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { send } from '@/admin/lib/admin';

// New link (link = null) or editing one. A file can be up to 200 MB, so a
// progress bar shows while it uploads.
const props = defineProps<{
    link: { id: number; title: string; url: string; isFile: boolean; active: boolean; fileName: string | null; downloadUrl: string | null } | null;
}>();

const form = useForm<{ title: string; link_type: 'external' | 'file'; url: string; file: File | null; active: boolean }>({
    title: props.link?.title ?? '',
    link_type: props.link?.isFile ? 'file' : 'external',
    url: props.link?.url ?? '',
    file: null,
    active: props.link?.active ?? true,
});

function submit(): void {
    if (props.link) {
        send(form, 'put', update.url(props.link.id));
    } else {
        send(form, 'post', store.url());
    }
}

function pick(event: Event): void {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="link ? __('Editar enlace de interés') : __('Nuevo enlace de interés')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form method="POST" enctype="multipart/form-data" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="title" :value="__('Título')" />
                            <TextInput id="title" v-model="form.title" name="title" type="text" class="mt-1 block w-full" required />
                            <InputError :message="form.errors.title" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel :value="__('Tipo de enlace')" />
                            <div class="mt-1 flex gap-6">
                                <label class="inline-flex items-center gap-2">
                                    <input v-model="form.link_type" type="radio" name="link_type" value="external" class="border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    <span class="text-sm text-slate-700">{{ __('Enlace externo') }}</span>
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input v-model="form.link_type" type="radio" name="link_type" value="file" class="border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    <span class="text-sm text-slate-700">{{ __('Archivo descargable') }}</span>
                                </label>
                            </div>
                            <InputError :message="form.errors.link_type" class="mt-2" />
                        </div>

                        <div v-show="form.link_type === 'external'">
                            <InputLabel for="url" :value="__('URL')" />
                            <TextInput id="url" v-model="form.url" name="url" type="text" class="mt-1 block w-full" />
                            <InputError :message="form.errors.url" class="mt-2" />
                        </div>

                        <div v-show="form.link_type === 'file'">
                            <InputLabel for="file" :value="__('Archivo (xlsx, xls, csv, pdf, doc, docx — máx 200MB)')" />
                            <input id="file" name="file" type="file" class="field-file mt-1" @input="pick">
                            <div v-if="form.progress" class="mt-2">
                                <div class="h-2 w-full overflow-hidden rounded-full bg-slate-200">
                                    <div class="h-2 rounded-full bg-emerald-600 transition-all" :style="{ width: `${form.progress.percentage}%` }"></div>
                                </div>
                                <p class="mt-1 text-sm text-slate-500"><span>{{ form.progress.percentage }}%</span> {{ __('subido') }}</p>
                            </div>
                            <p v-if="link?.isFile" class="mt-1 text-sm text-slate-500">{{ __('Archivo actual:') }} <a :href="link.downloadUrl ?? undefined" class="text-emerald-700 hover:underline">{{ link.fileName }}</a>. {{ __('Sube uno nuevo solo si quieres reemplazarlo.') }}</p>
                            <InputError :message="form.errors.file" class="mt-2" />
                        </div>


                        <div class="flex items-center">
                            <Checkbox id="active" v-model="form.active" name="active" value="1" />
                            <label for="active" class="ms-2 text-sm text-slate-600">{{ __('Activo (visible en el sitio público)') }}</label>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ form.processing && form.file ? __('Subiendo...') : (link ? __('Actualizar') : __('Guardar')) }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
