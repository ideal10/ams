<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store, update } from '@/actions/App/Http/Controllers/ServiceController';
import BackLink from '@/admin/components/BackLink.vue';
import IconPicker from '@/admin/components/IconPicker.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextArea from '@/admin/components/form/TextArea.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { FeaturedIcons } from '@/admin/lib/icon-search';
import type { IconSelection } from '@/admin/types/components';

// New service (service = null) or editing one.
const props = defineProps<{
    service: { id: number; name: string; description: string; svg: string } | null;
    iconFeatured: FeaturedIcons;
    iconSelected: IconSelection;
}>();

const form = useForm({
    name: props.service?.name ?? '',
    description: props.service?.description ?? '',
    svg: props.iconSelected.key,
});

function submit(): void {
    if (props.service) {
        form.put(update.url(props.service.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="service ? __('Editar servicio') : __('Nuevo servicio')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form method="POST" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="name" :value="__('Nombre del servicio')" />
                            <TextInput id="name" v-model="form.name" name="name" type="text" class="mt-1 block w-full" required />
                            <InputError :message="form.errors.name" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="description" :value="__('Descripción')" />
                            <TextArea id="description" v-model="form.description" name="description" rows="4" class="mt-1 block w-full" required />
                            <InputError :message="form.errors.description" class="mt-2" />
                        </div>

                        <IconPicker v-model="form.svg" :featured="iconFeatured" :selected-svg="iconSelected.svg" :selected-label="iconSelected.label" :hint="__('Así se verá en la tarjeta del servicio en la página de inicio.')" :error="form.errors.svg" />
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ service ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
