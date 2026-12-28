<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTypeController';
import type { PropertyType } from '@/office/types/treasury/settings/PropertyType';
import propertyTypesRoutes from '@/routes/office/treasury/property_tax_settings/property_types';

const props = defineProps<{ propertyType: PropertyType }>();

const form = useForm({
    name: props.propertyType.name,
    code: props.propertyType.code,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.property_types.create" :create-href="propertyTypesRoutes.create().url" :back-href="propertyTypesRoutes.index().url" :layout="PropertyTax" title="Editar Tipo de Predio" :form="form" @submit="form.put(update(propertyType).url)">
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
