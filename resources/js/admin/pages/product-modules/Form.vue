<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store, update, uploadImage } from '@/actions/App/Http/Controllers/ProductModuleController';
import BackLink from '@/admin/components/BackLink.vue';
import IconPicker from '@/admin/components/IconPicker.vue';
import MarkdownEditor from '@/admin/components/MarkdownEditor.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextArea from '@/admin/components/form/TextArea.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { FeaturedIcons } from '@/admin/lib/icon-search';
import { slugPreview } from '@/admin/lib/slug';
import type { IconSelection } from '@/admin/types/components';
import { show } from '@/routes/site/product-modules';

// New product module (productModule = null) or editing one. The page address
// (slug) is generated from the name when creating and never changes.
const props = defineProps<{
    productModule: { id: number; slug: string; name: string; body: string; icon: string; wide: boolean; content: string | null } | null;
    iconFeatured: FeaturedIcons;
    iconSelected: IconSelection;
}>();

const form = useForm({
    name: props.productModule?.name ?? '',
    body: props.productModule?.body ?? '',
    icon: props.iconSelected.key,
    wide: props.productModule?.wide ?? false,
    content: props.productModule?.content ?? '',
});

function submit(): void {
    if (props.productModule) {
        form.put(update.url(props.productModule.slug));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="productModule ? __('Editar componente') : __('Nuevo componente')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form method="POST" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="name" :value="__('Nombre')" />
                            <TextInput id="name" v-model="form.name" name="name" type="text" class="mt-1 block w-full" required />
                            <InputError :message="form.errors.name" class="mt-2" />

                            <p v-if="productModule" class="mt-2 text-sm text-slate-500">
                                {{ __('Dirección de la página:') }}
                                <a :href="show.url(productModule.slug)" target="_blank" rel="noopener" class="font-medium text-emerald-700 hover:underline">/componentes/{{ productModule.slug }}</a>
                            </p>
                            <p v-else class="mt-2 text-sm text-slate-500">
                                {{ __('Dirección de la página:') }}
                                <span class="font-medium text-slate-700">/componentes/<span>{{ slugPreview(form.name) || '…' }}</span></span>.
                                {{ __('Se crea a partir del nombre y no cambia después.') }}
                            </p>
                        </div>

                        <div>
                            <InputLabel for="body" :value="__('Descripción corta (tarjeta)')" />
                            <TextArea id="body" v-model="form.body" name="body" rows="2" class="mt-1 block w-full" required />
                            <InputError :message="form.errors.body" class="mt-2" />
                        </div>

                        <IconPicker v-model="form.icon" :featured="iconFeatured" :selected-svg="iconSelected.svg" :selected-label="iconSelected.label" :hint="__('Así se verá en la página Ideal.10 y en la tarjeta «Procesos integrados» del inicio.')" :error="form.errors.icon" />

                        <div class="flex items-center">
                            <Checkbox id="wide" v-model="form.wide" name="wide" value="1" />
                            <label for="wide" class="ms-2 text-sm text-slate-600">{{ __('Tarjeta ancha (ocupa 2 columnas en la grilla)') }}</label>
                        </div>

                        <MarkdownEditor v-model="form.content" :upload-url="uploadImage.url()" :error="form.errors.content" />
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ productModule ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
