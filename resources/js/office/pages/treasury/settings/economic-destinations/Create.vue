<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/EconomicDestinationController';
import economicDestinationsRoutes from '@/routes/office/treasury/property_tax_settings/economic_destinations';

const form = useForm({
    name: null as string | null,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.economic_destinations.create" :create-href="economicDestinationsRoutes.create().url" :back-href="economicDestinationsRoutes.index().url" :layout="PropertyTax" title="Crear Destino Económico" :form="form" @submit="form.post(store().url)">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
