<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/private/components/state/ErrorAlert.vue';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import type { Property } from '@/private/types/treasury/Property';

const { property } = defineProps<{
    property: Property;
}>();

const page = usePage<{ errors: Record<string, string> }>();

const form = useForm({
    purpose: null as string | null,
});
</script>

<template>
    <FormPage :layout="PropertyTax" title="Generar Paz y Salvo" :form="form" @submit="form.post(store(property).url)">
        <div class="alert alert-info">
            <strong>Generar paz y salvo para el predio {{ property.cadastral_code }}</strong>
        </div>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>

        <FormSection>
            <FormField id="purpose" label="Propósito (opcional)" :error="form.errors.purpose">
                <TextInput id="purpose" v-model="form.purpose"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
