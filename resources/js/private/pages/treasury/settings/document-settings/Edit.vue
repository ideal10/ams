<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import TextareaInput from '@/private/components/forms/inputs/TextareaInput.vue';
import { preview, update } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/DocumentSettingController';

type LegalTextField = 'legal_basis_text' | 'appeal_text' | 'notification_text';

type DocumentSettings = {
    treasurer_name: string | null;
    treasurer_title: string | null;
    clearance_signer_name: string | null;
    clearance_signer_title: string | null;
    legal_basis_text: string | null;
    appeal_text: string | null;
    notification_text: string | null;
    barcode_prefix: string | null;
    barcode_code: string | null;
};

const props = defineProps<{
    settings: DocumentSettings;
    /** Label of each persuasive invoice legal text, also printed (uppercase) in the PDF while it is empty. */
    labels: Record<LegalTextField, string>;
    /** The fixed invoice wording before and after each legal text. */
    preview_context: Record<LegalTextField, [string, string]>;
}>();

const form = useForm({ ...props.settings });

const legalTextFields: Array<{ field: LegalTextField; id: string }> = [
    { field: 'legal_basis_text', id: 'legal-basis-text' },
    { field: 'appeal_text', id: 'appeal-text' },
    { field: 'notification_text', id: 'notification-text' },
];

function openPdfPreview(): void {
    const query = Object.fromEntries(legalTextFields.map(({ field }) => [field, form[field] ?? '']));

    window.open(preview.url({ query }), '_blank');
}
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

        <FormSection title="Textos de la factura persuasiva">
            <FormField v-for="{ field, id } in legalTextFields" :key="field" :id="id" :label="labels[field]" :error="form.errors[field]" :span="3">
                <TextareaInput :id="id" v-model="form[field]" :error="form.errors[field]" :rows="2"></TextareaInput>
                <div class="legal-text-preview small text-muted mt-1 p-2 rounded">
                    <span class="fw-semibold">Vista previa:</span>
                    …{{ preview_context[field][0] }}<mark v-if="form[field]" class="legal-text-value">{{ form[field] }}</mark><span v-else class="legal-text-missing">{{ labels[field].toLocaleUpperCase('es') }}</span>{{ preview_context[field][1] }}…
                </div>
            </FormField>
            <div class="col-12">
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="openPdfPreview">Vista previa PDF</button>
                <span class="form-text ms-2">Usa los textos sin guardar y datos de ejemplo; no guarda nada.</span>
            </div>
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

<style scoped>
.legal-text-preview {
    background-color: #f4f5f7;
}

.legal-text-value {
    background-color: #e7f1ff;
    padding: 0 0.15em;
}

.legal-text-missing {
    background-color: #ffff00;
    color: #000;
}
</style>
