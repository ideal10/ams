<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store, update, uploadImage } from '@/actions/App/Http/Controllers/PublicationController';
import BackLink from '@/admin/components/BackLink.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import MarkdownEditor from '@/admin/components/MarkdownEditor.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { send } from '@/admin/lib/admin';

type Importance = 'normal' | 'important' | 'urgent';

// New publication (publication = null) or editing one. `today` is the
// user time zone's date, the default publication day.
const props = defineProps<{
    publication: {
        id: number;
        title: string;
        content: string | null;
        link: string | null;
        importance: Importance;
        starts_on: string;
        ends_on: string | null;
        imageUrl: string | null;
        fileName: string | null;
    } | null;
    today: string;
}>();

const form = useForm<{ title: string; starts_on: string; ends_on: string; link: string; content: string; importance: Importance; image: File | null; remove_image: boolean }>({
    title: props.publication?.title ?? '',
    starts_on: props.publication?.starts_on ?? props.today,
    ends_on: props.publication?.ends_on ?? '',
    link: props.publication?.link ?? '',
    content: props.publication?.content ?? '',
    importance: props.publication?.importance ?? 'normal',
    image: null,
    remove_image: false,
});

function submit(): void {
    if (props.publication) {
        send(form, 'put', update.url(props.publication.id));
    } else {
        send(form, 'post', store.url());
    }
}

function pickImage(event: Event): void {
    form.image = (event.target as HTMLInputElement).files?.[0] ?? null;
    form.remove_image = false;
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="publication ? __('Editar publicación') : __('Nueva publicación')" />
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

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="starts_on" :value="__('Fecha de publicación')" />
                                <input id="starts_on" v-model="form.starts_on" name="starts_on" type="date" class="field-input mt-1" required>
                                <InputError :message="form.errors.starts_on" class="mt-2" />
                            </div>
                            <div>
                                <InputLabel for="ends_on" :value="__('Fecha de fin (opcional)')" />
                                <input id="ends_on" v-model="form.ends_on" name="ends_on" type="date" class="field-input mt-1" :min="form.starts_on">
                                <p class="mt-1 text-xs text-slate-500">{{ __('Después de este día deja de verse sola. Vacía, se queda hasta que la quites.') }}</p>
                                <InputError :message="form.errors.ends_on" class="mt-2" />
                            </div>
                        </div>

                        <div>
                            <InputLabel for="importance" :value="__('Importancia')" />
                            <select id="importance" v-model="form.importance" name="importance" class="field-input mt-1" required>
                                <option value="normal">{{ __('Normal') }}</option>
                                <option value="important">{{ __('Importante') }}</option>
                                <option value="urgent">{{ __('Urgente') }}</option>
                            </select>
                            <p class="mt-1 text-xs text-slate-500">{{ __('Las importantes se destacan en el inicio de financiero. Las urgentes, además, aparecen como anuncio al iniciar sesión.') }}</p>
                            <InputError :message="form.errors.importance" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="image" :value="__('Imagen de portada (jpg, jpeg, png, webp — máx 2MB, opcional)')" />
                            <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="field-file mt-1" @input="pickImage">
                            <div v-if="publication?.imageUrl && !form.remove_image" class="mt-2 flex items-center gap-3 text-sm text-slate-500">
                                <img :src="publication.imageUrl" :alt="publication.title" class="h-14 w-24 rounded border border-slate-200 object-cover">
                                <span>{{ __('Imagen actual:') }} <span class="font-medium text-slate-700">{{ publication.fileName }}</span>.</span>
                                <button type="button" class="text-red-600 hover:underline" @click="form.remove_image = true; form.image = null">{{ __('Quitar imagen') }}</button>
                            </div>
                            <p v-else-if="form.remove_image" class="mt-2 text-sm text-slate-500">{{ __('La imagen se quitará al guardar.') }}</p>
                            <InputError :message="form.errors.image" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="link" :value="__('Enlace (opcional)')" />
                            <TextInput id="link" v-model="form.link" name="link" type="url" class="mt-1 block w-full" placeholder="https://" />
                            <InputError :message="form.errors.link" class="mt-2" />
                        </div>

                        <MarkdownEditor v-model="form.content" :upload-url="uploadImage.url()" :error="form.errors.content" />
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ publication ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
