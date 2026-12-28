<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTypeController';
import propertyTypesRoutes from '@/routes/office/treasury/property_tax_settings/property_types';

const form = useForm({
    name: null as string | null,
    code: null as string | null,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.property_types.create" :create-href="propertyTypesRoutes.create().url" :back-href="propertyTypesRoutes.index().url" :layout="PropertyTax" title="Crear Tipo de Predio" :form="form" @submit="form.post(store().url)">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name"></TextInput>
            </FormField>
            <FormField id="code" label="Código" :error="form.errors.code" required>
                <TextInput id="code" v-model="form.code"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
