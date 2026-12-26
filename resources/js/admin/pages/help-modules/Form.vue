<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { index as articles } from '@/actions/App/Http/Controllers/HelpArticleController';
import { index, store, update } from '@/actions/App/Http/Controllers/HelpModuleController';
import BackLink from '@/admin/components/BackLink.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';

// New help module (module = null) or editing one.
const props = defineProps<{
    module: { id: number; name: string; financiero_module_id: number | null } | null;
    financieroModules: { id: number; name: string }[];
}>();

const form = useForm<{ financiero_module_id: number | ''; name: string }>({
    financiero_module_id: props.module?.financiero_module_id ?? '',
    name: props.module?.name ?? '',
});

function financieroName(id: number | ''): string {
    return props.financieroModules.find((option) => option.id === id)?.name ?? '';
}

// Picking a Financiero module fills in the name while it is empty or still
// the previous module's name; a name typed by hand is kept.
function pickFinancieroModule(event: Event): void {
    const previous = financieroName(form.financiero_module_id);
    const picked = (event.target as HTMLSelectElement).value;
    form.financiero_module_id = picked === '' ? '' : Number(picked);

    if (form.name === '' || form.name === previous) {
        form.name = financieroName(form.financiero_module_id);
    }
}

function submit(): void {
    form.transform((data) => ({ ...data, financiero_module_id: data.financiero_module_id === '' ? null : data.financiero_module_id }));

    if (props.module) {
        form.put(update.url(props.module.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="module ? __('Editar módulo de ayuda') : __('Nuevo módulo de ayuda')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="module ? articles.url(module.id) : index.url()" />

            <div class="card">
                <form method="POST" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="financiero_module_id" :value="__('Módulo de financiero')" />
                            <select id="financiero_module_id" :value="form.financiero_module_id" name="financiero_module_id" class="field-input mt-1" @change="pickFinancieroModule">
                                <option value="">{{ __('Ayuda general (todos los usuarios)') }}</option>
                                <option v-for="option in financieroModules" :key="option.id" :value="option.id">{{ option.name }}</option>
                            </select>
                            <p class="mt-1 text-sm text-slate-500">{{ __('Cada usuario de financiero ve solo la ayuda de los módulos que puede abrir. La ayuda general la ven todos.') }}</p>
                            <InputError :message="form.errors.financiero_module_id" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="name" :value="__('Nombre')" />
                            <TextInput id="name" v-model="form.name" name="name" type="text" class="mt-1 block w-full" required />
                            <p class="mt-1 text-sm text-slate-500">{{ __('Así aparece el módulo en la ayuda de financiero.') }}</p>
                            <InputError :message="form.errors.name" class="mt-2" />
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ module ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
