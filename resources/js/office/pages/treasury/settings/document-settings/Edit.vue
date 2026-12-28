<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { UiAlert, UiButton, UiSpinner } from '@ideal10/stylebook';
import Modal from '@/shared/components/Modal.vue';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import TextareaInput from '@/office/components/forms/inputs/TextareaInput.vue';
import BooleanInput from '@/office/components/forms/inputs/BooleanInput.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import type { SelectOption } from '@/office/components/forms/inputs/SelectInput.vue';
import { preview, update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/DocumentSettingController';

type LegalTextField = 'legal_basis_text' | 'appeal_text' | 'notification_text';

type PersuasiveInvoiceGenerationMode = 'mass' | 'manual' | 'both';

type DocumentSettings = {
    treasurer_name: string | null;
    treasurer_title: string | null;
    treasurer_title_article: string | null;
    issuer_uses_treasurer_title: boolean | null;
    clearance_signer_name: string | null;
    clearance_signer_title: string | null;
    legal_basis_text: string | null;
    appeal_text: string | null;
    notification_text: string | null;
    barcode_prefix: string | null;
    barcode_code: string | null;
    persuasive_invoice_generation_mode: PersuasiveInvoiceGenerationMode;
};

const props = defineProps<{
    settings: DocumentSettings;
    /** How the tenant can issue persuasive invoices: mass generation, one property at a time, or both. */
    generation_modes: SelectOption[];
    /** Label of each persuasive invoice legal text, also printed (uppercase) in the PDF while it is empty. */
    labels: Record<LegalTextField, string>;
    /** The fixed invoice wording before and after each legal text. */
    preview_context: Record<LegalTextField, [string, string]>;
    treasurer_title_label: string;
    treasurer_title_articles: string[];
    tenant_entity: string | null;
    tenant_name: string | null;
}>();

const form = useForm({
    ...props.settings,
    treasurer_title_article: props.settings.treasurer_title_article ?? 'El',
    issuer_uses_treasurer_title: props.settings.issuer_uses_treasurer_title ?? false,
});


const legalTextFields: Array<{ field: LegalTextField; id: string }> = [
    { field: 'legal_basis_text', id: 'legal-basis-text' },
    { field: 'appeal_text', id: 'appeal-text' },
    { field: 'notification_text', id: 'notification-text' },
];

const pdfPreviewOpen = ref(false);
const pdfPreviewUrl = ref<string | null>(null);
const pdfPreviewError = ref<string | null>(null);

/**
 * Renders the preview with the unsaved values and shows it in a modal. It is
 * fetched from this page rather than opened in a new tab because, embedded in
 * Financiero, the session cookie is partitioned to the embed and a new tab
 * would ask the user to sign in again.
 */
async function openPdfPreview(): Promise<void> {
    closePdfPreview();
    pdfPreviewOpen.value = true;

    const query: Record<string, string> = {
        treasurer_name: form.treasurer_name ?? '',
        treasurer_title: form.treasurer_title ?? '',
        treasurer_title_article: form.treasurer_title_article ?? '',
        issuer_uses_treasurer_title: form.issuer_uses_treasurer_title ? '1' : '0',
        ...Object.fromEntries(legalTextFields.map(({ field }) => [field, form[field] ?? ''])),
    };

    try {
        const response = await fetch(preview.url({ query }), {
            credentials: 'same-origin',
            headers: { Accept: 'application/pdf, application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            const body = await response.json().catch(() => null);
            pdfPreviewError.value = body?.message ?? `No se pudo generar la vista previa (error ${response.status}).`;

            return;
        }

        const blob = await response.blob();

        // Closed while it was rendering.
        if (!pdfPreviewOpen.value) {
            return;
        }

        pdfPreviewUrl.value = URL.createObjectURL(blob);
    } catch {
        pdfPreviewError.value = 'No se pudo generar la vista previa.';
    }
}

function closePdfPreview(): void {
    pdfPreviewOpen.value = false;
    pdfPreviewError.value = null;

    if (pdfPreviewUrl.value) {
        URL.revokeObjectURL(pdfPreviewUrl.value);
        pdfPreviewUrl.value = null;
    }
}

function onPdfPreviewToggle(open: boolean): void {
    if (!open) {
        closePdfPreview();
    }
}

const issuerArticle = computed(() => (form.issuer_uses_treasurer_title ? form.treasurer_title_article : 'La'));
const issuerPreview = computed(() => (form.issuer_uses_treasurer_title ? form.treasurer_title : props.tenant_entity) ?? '');
</script>

<template>
    <FormPage :layout="PropertyTax" title="Parámetros de documentos prediales" :form="form" @submit="form.patch(update().url)">
        <FormSection title="Firmas">
            <FormField id="treasurer-name" label="Tesorero (facturas persuasivas y notificaciones)" :error="form.errors.treasurer_name">
                <TextInput id="treasurer-name" v-model="form.treasurer_name" :error="form.errors.treasurer_name"></TextInput>
            </FormField>
            <FormField id="treasurer-title" label="Cargo del tesorero" :error="form.errors.treasurer_title ?? form.errors.treasurer_title_article">
                <div class="flex flex-nowrap gap-1">
                    <select
                        id="treasurer-title-article"
                        v-model="form.treasurer_title_article"
                        :class="['ui-control', 'w-18 shrink-0', form.errors.treasurer_title_article ? 'ui-control--invalid' : '']"
                        aria-label="Artículo del cargo del tesorero"
                    >
                        <option v-for="article in treasurer_title_articles" :key="article" :value="article">{{ article }}</option>
                    </select>
                    <TextInput id="treasurer-title" v-model="form.treasurer_title" :error="form.errors.treasurer_title"></TextInput>
                </div>
            </FormField>
            <div class="ui-span-full">
                <BooleanInput
                    id="issuer-uses-treasurer-title"
                    v-model="form.issuer_uses_treasurer_title"
                    label="Iniciar la factura persuasiva con el cargo del tesorero en lugar del nombre de la entidad"
                    :error="form.errors.issuer_uses_treasurer_title"
                ></BooleanInput>
                <div class="mt-1 rounded-control bg-sunken p-2 text-note text-muted">
                    <span class="font-semibold">Vista previa:</span>
                    {{ issuerArticle }} <mark v-if="issuerPreview" class="bg-primary-soft px-0.5 text-copy">{{ issuerPreview }}</mark><span v-else class="bg-yellow-300 text-black">{{ treasurer_title_label.toLocaleUpperCase('es') }}</span> del {{ tenant_name }}, en uso de sus facultades legales y reglamentarias…
                </div>
            </div>
            <FormField id="clearance-signer-name" label="Firmante del paz y salvo" :error="form.errors.clearance_signer_name">
                <TextInput id="clearance-signer-name" v-model="form.clearance_signer_name" :error="form.errors.clearance_signer_name"></TextInput>
            </FormField>
            <FormField id="clearance-signer-title" label="Cargo del firmante del paz y salvo" :error="form.errors.clearance_signer_title">
                <TextInput id="clearance-signer-title" v-model="form.clearance_signer_title" :error="form.errors.clearance_signer_title"></TextInput>
            </FormField>
        </FormSection>

        <FormSection title="Generación de facturas persuasivas">
            <FormField
                id="persuasive-invoice-generation-mode"
                label="Forma de generación"
                :error="form.errors.persuasive_invoice_generation_mode"
            >
                <SelectInput
                    id="persuasive-invoice-generation-mode"
                    v-model="form.persuasive_invoice_generation_mode"
                    :options="generation_modes"
                    :error="form.errors.persuasive_invoice_generation_mode"
                ></SelectInput>
                <p class="mt-1 text-note text-muted">
                    Define si las facturas persuasivas se generan de forma masiva, una a una por predio (PDF individual) o de ambas
                    formas. Las facturas generadas de la forma elegida se publican en Notificaciones jurídicas.
                </p>
            </FormField>
        </FormSection>

        <FormSection title="Textos de la factura persuasiva">
            <FormField v-for="{ field, id } in legalTextFields" :key="field" :id="id" :label="labels[field]" :error="form.errors[field]" :span="3">
                <TextareaInput :id="id" v-model="form[field]" :error="form.errors[field]" :rows="2"></TextareaInput>
                <div class="mt-1 rounded-control bg-sunken p-2 text-note text-muted">
                    <span class="font-semibold">Vista previa:</span>
                    …{{ preview_context[field][0] }}<mark v-if="form[field]" class="bg-primary-soft px-0.5 text-copy">{{ form[field] }}</mark><span v-else class="bg-yellow-300 text-black">{{ labels[field].toLocaleUpperCase('es') }}</span>{{ preview_context[field][1] }}…
                </div>
            </FormField>
            <div class="ui-span-full flex items-center gap-2">
                <UiButton size="sm" label="Vista previa PDF" @click="openPdfPreview"></UiButton>
                <span class="text-note text-muted">Usa los valores sin guardar y datos de ejemplo; no guarda nada.</span>
            </div>
            <Modal :model-value="pdfPreviewOpen" title="Vista previa de la factura persuasiva" size="xl" @update:model-value="onPdfPreviewToggle">
                <UiAlert v-if="pdfPreviewError" tone="danger" :message="pdfPreviewError"></UiAlert>
                <iframe v-else-if="pdfPreviewUrl" :src="pdfPreviewUrl" title="Vista previa de la factura persuasiva" class="h-[75vh] w-full border-0"></iframe>
                <div v-else class="flex h-[75vh] w-full items-center justify-center">
                    <UiSpinner label="Generando vista previa…"></UiSpinner>
                </div>
            </Modal>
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
