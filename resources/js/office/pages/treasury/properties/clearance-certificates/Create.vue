<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { UiAlert } from '@ideal10/stylebook';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import { formatCurrency } from '@/office/formatting';
import { create as createInvoice } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import type { Property } from '@/office/types/treasury/Property';
import propertyClearanceCertificatesRoutes from '@/routes/office/treasury/properties/clearance_certificates';

const page = usePage<{ errors: Record<string, string> }>();

const { property } = defineProps<{
    property: Property;
    has_current_vigencia: boolean;
    has_debt: boolean;
    debt_total: string;
}>();


const form = useForm({
    purpose: null as string | null,
    cash_receipt_number: null as string | null,
});
</script>

<template>
    <FormPage create-route="office.treasury.properties.clearance_certificates.create" :create-href="propertyClearanceCertificatesRoutes.create(property.id!).url" :back-href="propertyClearanceCertificatesRoutes.index(property.id!).url" :layout="PropertyTax" title="Generar Paz y Salvo" :form="form" :submit-disabled="has_debt || !has_current_vigencia" @submit="form.post(store(property).url)">
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <UiAlert tone="info">
            <strong>Generar paz y salvo para el predio {{ property.cadastral_code }}</strong>
        </UiAlert>

        <UiAlert v-if="!has_current_vigencia" tone="danger">
            <strong>No se puede generar el paz y salvo.</strong>
            El predio no tiene registro para la vigencia actual.
        </UiAlert>

        <UiAlert v-else-if="has_debt" tone="danger">
            <strong>No se puede generar el paz y salvo.</strong>
            El predio tiene deuda pendiente por {{ formatCurrency(Number(debt_total)) }}.
            <Link :href="createInvoice(property).url" class="font-semibold underline">Generar factura predial</Link>
        </UiAlert>

        <FormSection v-else>
            <FormField id="purpose" label="Propósito (opcional)" :error="form.errors.purpose">
                <TextInput id="purpose" v-model="form.purpose"></TextInput>
            </FormField>
            <FormField id="cash_receipt_number" label="Recibo de caja (opcional)" :error="form.errors.cash_receipt_number">
                <TextInput id="cash_receipt_number" v-model="form.cash_receipt_number"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
