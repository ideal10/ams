<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/DocumentSettingController';

type DocumentSettings = {
    treasurer_name: string | null;
    treasurer_title: string | null;
    clearance_signer_name: string | null;
    clearance_signer_title: string | null;
    property_tax_article: string | null;
    notification_article: string | null;
    barcode_prefix: string | null;
    barcode_code: string | null;
};

const props = defineProps<{
    settings: DocumentSettings;
}>();

const form = useForm({ ...props.settings });
</script>

<template>
    <FormPage :layout="PropertyTax" title="Parámetros de documentos prediales" :form="form" @submit="form.patch(update())">
        <FormSection title="Firmas">
            <FormField id="treasurer-name" label="Tesorero (facturas persuasivas y notificaciones)" :error="form.errors.treasurer_name">
                <TextInput id="treasurer-name" v-model="form.treasurer_name" :error="form.errors.treasurer_name"></TextInput>
            </FormField>
            <FormField id="treasurer-title" label="Cargo del tesorero" :error="form.errors.treasurer_title">
                <TextInput id="treasurer-title" v-model="form.treasurer_title" :error="form.errors.treasurer_title"></TextInput>
            </FormField>
            <FormField id="clearance-signer-name" label="Firmante del paz y salvo" :error="form.errors.clearance_signer_name">
                <TextInput id="clearance-signer-name" v-model="form.clearance_signer_name" :error="form.errors.clearance_signer_name"></TextInput>
            </FormField>
            <FormField id="clearance-signer-title" label="Cargo del firmante del paz y salvo" :error="form.errors.clearance_signer_title">
                <TextInput id="clearance-signer-title" v-model="form.clearance_signer_title" :error="form.errors.clearance_signer_title"></TextInput>
            </FormField>
        </FormSection>

        <FormSection title="Artículos citados">
            <FormField id="property-tax-article" label="Acuerdo o estatuto del impuesto predial" :error="form.errors.property_tax_article">
                <TextInput id="property-tax-article" v-model="form.property_tax_article" :error="form.errors.property_tax_article"></TextInput>
            </FormField>
            <FormField id="notification-article" label="Artículos de notificación" :error="form.errors.notification_article">
                <TextInput id="notification-article" v-model="form.notification_article" :error="form.errors.notification_article"></TextInput>
            </FormField>
        </FormSection>

        <FormSection title="Código de barras de las facturas">
            <FormField id="barcode-prefix" label="Prefijo (identificador de aplicación)" :error="form.errors.barcode_prefix">
                <TextInput id="barcode-prefix" v-model="form.barcode_prefix" :error="form.errors.barcode_prefix"></TextInput>
            </FormField>
            <FormField id="barcode-code" label="Código de la entidad" :error="form.errors.barcode_code">
                <TextInput id="barcode-code" v-model="form.barcode_code" :error="form.errors.barcode_code"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
