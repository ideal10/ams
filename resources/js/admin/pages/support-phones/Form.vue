<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index, store, update } from '@/actions/App/Http/Controllers/SupportPhoneController';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';

// New number (phone = null) or editing one.
const props = defineProps<{
    phone: { id: number; number: string; type: 'whatsapp' | 'dial'; active: boolean } | null;
}>();

const form = useForm({
    number: props.phone?.number ?? '',
    type: props.phone?.type ?? 'whatsapp',
    active: props.phone?.active ?? true,
});

function submit(): void {
    if (props.phone) {
        form.put(update.url(props.phone.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="phone ? __('Editar número de contacto') : __('Nuevo número de contacto')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form method="POST" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="number" :value="__('Número')" />
                            <TextInput id="number" v-model="form.number" name="number" type="tel" inputmode="tel" class="mt-1 block w-full" placeholder="312 586 3064" required />
                            <p class="mt-1 text-sm text-slate-500">{{ __('Número colombiano de 10 dígitos, sin +57 (se agrega solo): celular 3xx xxx xxxx o fijo 60x xxx xxxx. WhatsApp solo funciona con celulares.') }}</p>
                            <InputError :message="form.errors.number" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel :value="__('Tipo de contacto')" />
                            <div class="mt-1 flex gap-6">
                                <label class="inline-flex items-center gap-2">
                                    <input v-model="form.type" type="radio" name="type" value="whatsapp" class="border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    <span class="text-sm text-slate-700">WhatsApp</span>
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input v-model="form.type" type="radio" name="type" value="dial" class="border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    <span class="text-sm text-slate-700">{{ __('Llamada') }}</span>
                                </label>
                            </div>
                            <InputError :message="form.errors.type" class="mt-2" />
                        </div>

                        <div class="flex items-center">
                            <Checkbox id="active" v-model="form.active" name="active" value="1" />
                            <label for="active" class="ms-2 text-sm text-slate-600">{{ __('Activo (visible en el sitio público)') }}</label>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ phone ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
