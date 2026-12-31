<script setup lang="ts">
import { computed } from 'vue';
import { UiDetails, UiPanel, UiTable, type UiColumn } from '@ideal10/stylebook';
import { index } from '@/actions/App/Office/Http/Controllers/Treasury/ElectronicPaymentController';
import { show as showInvoice } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { show as showAuthorizedInvoice } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import { show as showIcaDeclaration } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaDeclarationController';
import Layout from '@/office/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import PaymentStatusBadge from '@/office/pages/treasury/electronic-payments/PaymentStatusBadge.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { formatCurrency, formatDate, formatDatetime } from '@/office/formatting';
import type { ElectronicPaymentDetail } from '@/office/types/treasury/ElectronicPayment';

const { payment } = defineProps<{ payment: ElectronicPaymentDetail }>();

const { can } = usePermissions();

const paymentDetails = computed(() => [
    { label: 'Estado', key: 'status' },
    { label: 'Valor', value: `${formatCurrency(Number(payment.amount))} ${payment.currency ?? ''}`.trim() },
    { label: 'Iniciado', value: formatDatetime(payment.created_at) },
    { label: 'Finalizado', value: payment.processed_at ? formatDatetime(payment.processed_at) : '—' },
    { label: 'Pasarela', value: payment.provider ?? '—' },
    { label: 'Ticket', value: payment.ticket ?? '—' },
    { label: 'CUS', value: payment.cus ?? '—' },
    { label: 'Referencia', value: payment.id },
]);

const documentDetails = computed(() => [
    { label: 'Tipo', value: payment.kind_label },
    { label: 'Concepto', value: payment.concept ?? 'Ningún documento coincide con este pago' },
    ...(payment.cadastral_code ? [{ label: 'Cédula catastral', value: payment.cadastral_code }] : []),
    ...(payment.taxpayer ? [{ label: 'Contribuyente', value: payment.taxpayer }] : []),
    ...(payment.document ? [
        { label: 'Vigencias', value: payment.document.years.join(', ') || '—' },
        { label: 'Pague hasta', value: formatDate(payment.document.due_date) },
        { label: 'Estado del documento', key: 'document_status' },
    ] : []),
]);

/** The page of what was paid, for who may open it. */
const documentHref = computed(() => {
    if (payment.ica_declaration_id) {
        return can('treasury.ica_declarations.view') ? showIcaDeclaration(payment.ica_declaration_id).url : null;
    }

    const document = payment.document;

    if (!document?.property_id) {
        return null;
    }

    if (document.type === 'invoice') {
        return can('treasury.invoices.view')
            ? showInvoice({ property: document.property_id, invoice: document.id }).url
            : null;
    }

    return can('treasury.authorized_invoices.view')
        ? showAuthorizedInvoice({ property: document.property_id, authorized_invoice: document.id }).url
        : null;
});

const historyColumns: UiColumn[] = [
    { key: 'at', label: 'Fecha', format: (value) => (value ? formatDatetime(value) : '—') },
    { key: 'label', label: 'Evento' },
    { key: 'detail', label: 'Detalle', format: (value) => value ?? '—' },
];
</script>

<template>
    <Layout title="Pago en Línea">
        <template #actions>
            <ActionButtons :back-href="index().url" :search-href="index().url">
                <ActionBarLink v-if="documentHref" :href="documentHref" :label="payment.ica_declaration_id ? 'Ver declaración' : 'Ver factura'" icon="document"></ActionBarLink>
            </ActionButtons>
        </template>

        <div class="grid grid-cols-1 gap-gap md:grid-cols-2">
            <UiPanel title="Datos del Pago">
                <UiDetails :items="paymentDetails">
                    <template #status>
                        <PaymentStatusBadge :status="payment.status" :label="payment.status_label"></PaymentStatusBadge>
                    </template>
                </UiDetails>
            </UiPanel>
            <UiPanel title="Documento">
                <UiDetails :items="documentDetails">
                    <template #document_status>
                        <StatusBadge v-if="payment.document?.paid_at" label="Pagada" variant="success"></StatusBadge>
                        <StatusBadge v-else-if="payment.document?.annulled_at" label="Anulada"></StatusBadge>
                        <StatusBadge v-else label="Activa" variant="primary"></StatusBadge>
                    </template>
                </UiDetails>
            </UiPanel>
        </div>

        <UiPanel title="Historial">
            <UiTable
                :columns="historyColumns"
                :rows="payment.history"
                :row-tone="(row) => (row.failed ? 'danger' : undefined)"
                empty="La pasarela no ha informado nada de este pago."
            ></UiTable>
        </UiPanel>
    </Layout>
</template>
