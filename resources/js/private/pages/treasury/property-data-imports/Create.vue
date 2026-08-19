<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import SelectInput from '@/private/components/forms/inputs/SelectInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyDataImportResultController';

const { types } = defineProps<{
    types: { value: string; label: string }[];
}>();

const form = useForm({
    type: 'igac_r1',
    file: null as File | null,
});
</script>

<template>
    <FormPage :layout="PropertyTax" title="Nueva Importación de Datos Prediales" :form="form" @submit="form.post(store().url)">
        <FormSection>
            <FormField id="type" label="Tipo de archivo" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="types"></SelectInput>
            </FormField>

            <FormField
                id="file"
                label="Archivo IGAC"
                :error="form.errors.file"
                required
                hint="R1/R2 anual: líneas de 312/297 caracteres. Resolución: líneas de 410 caracteres. Codificación Windows-1252."
            >
                <input id="file" type="file" class="form-control form-control-sm"
                    :class="{ 'is-invalid': form.errors.file }"
                    @input="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null">
            </FormField>
        </FormSection>
    </FormPage>
</template>
