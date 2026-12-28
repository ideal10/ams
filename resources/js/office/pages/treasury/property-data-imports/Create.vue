<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import { UiFileInput } from '@ideal10/stylebook';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyDataImportResultController';
import propertyDataImportsRoutes from '@/routes/office/treasury/property_data_imports';

const { types } = defineProps<{
    types: { value: string; label: string }[];
}>();

const form = useForm({
    type: 'igac_r1',
    file: null as File | null,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_data_imports.create" :create-href="propertyDataImportsRoutes.create().url" :back-href="propertyDataImportsRoutes.index().url" :layout="PropertyTax" title="Nueva Importación de Datos Prediales" :form="form" @submit="form.post(store().url)">
        <FormSection>
            <FormField id="type" label="Tipo de archivo" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="types"></SelectInput>
            </FormField>

            <UiFileInput
                id="file"
                v-model="form.file"
                label="Archivo IGAC"
                :error="form.errors.file"
                required
                hint="R1/R2 anual: líneas de 312/297 caracteres. Resolución: líneas de 410 caracteres. Codificación Windows-1252."
                class="ui-span-2"
            ></UiFileInput>
        </FormSection>
    </FormPage>
</template>
