<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store, update } from '@/actions/App/Http/Controllers/ClientController';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { send } from '@/admin/lib/admin';

// New client (client = null) or editing one.
const props = defineProps<{
    client: { id: number; name: string; extra: boolean; img: string | null; fileName: string | null } | null;
}>();

const form = useForm<{ name: string; image: File | null; extra: boolean }>({ name: props.client?.name ?? '', image: null, extra: props.client?.extra ?? false });

function submit(): void {
    if (props.client) {
        send(form, 'put', update.url(props.client.id));
    } else {
        send(form, 'post', store.url());
    }
}

function pick(event: Event): void {
    form.image = (event.target as HTMLInputElement).files?.[0] ?? null;
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="client ? __('Editar cliente') : __('Nuevo cliente')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form method="POST" enctype="multipart/form-data" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="name" :value="__('Nombre del cliente')" />
                            <TextInput id="name" v-model="form.name" name="name" type="text" class="mt-1 block w-full" required />
                            <InputError :message="form.errors.name" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="image" :value="__('Logo del cliente (jpg, jpeg, png, webp, svg — máx 2MB)')" />
                            <input id="image" name="image" type="file" accept="image/*" class="field-file mt-1" @input="pick">
                            <p v-if="client?.img" class="mt-1 flex items-center gap-2 text-sm text-slate-500">
                                <img :src="client.img" :alt="client.name" class="h-10 w-10 rounded border border-slate-200 object-contain">
                                {{ __('Imagen actual:') }} <span class="font-medium text-slate-700">{{ client.fileName }}</span>. {{ __('Sube una nueva solo si quieres reemplazarla.') }}
                            </p>
                            <InputError :message="form.errors.image" class="mt-2" />
                        </div>

                        <div class="flex items-center">
                            <Checkbox id="extra" v-model="form.extra" name="extra" value="1" />
                            <label for="extra" class="ms-2 text-sm text-slate-600">{{ __('Solo mostrar en el carrusel de "Nosotros" (no en la grilla del home)') }}</label>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ client ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
