<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { router } from '@inertiajs/vue3';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { download, word, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';
import { formatCurrency, formatDate } from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import type { PersuasiveInvoice } from '@/office/types/treasury/PersuasiveInvoice';
import persuasiveInvoicesRoutes from '@/routes/office/treasury/persuasive_invoices';
import propertyPersuasiveInvoicesRoutes from '@/routes/office/treasury/properties/persuasive_invoices';

const { property, persuasiveInvoice } = defineProps<{
    property: Property;
    persuasiveInvoice: PersuasiveInvoice;
}>();

const invoiceDetails = [
    { label: 'Consecutivo', value: persuasiveInvoice.consecutive },
    { label: 'Vigencias', value: persuasiveInvoice.years.join(', ') },
    { label: 'Total', value: formatCurrency(persuasiveInvoice.amount), accent: true },
    { label: 'Fecha de vencimiento', value: formatDate(persuasiveInvoice.due_date) },
    { label: 'Generada', value: formatDate(persuasiveInvoice.created_at) },
    { label: 'Estado', key: 'status' },
];

const priorYearsDetails = [
    ...(persuasiveInvoice.prior_years_from && persuasiveInvoice.prior_years_to
        ? [{ label: 'Vigencias', value: `${persuasiveInvoice.prior_years_from} – ${persuasiveInvoice.prior_years_to}` }]
        : []),
    { label: 'Total', value: formatCurrency(persuasiveInvoice.prior_years_amount), accent: true },
];
</script>

<template>
    <Layout title="Factura Persuasiva">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.persuasive_invoices.create" :create-href="propertyPersuasiveInvoicesRoutes.create(property.id!).url" :back-href="propertyPersuasiveInvoicesRoutes.index(property.id!).url" :search-href="persuasiveInvoicesRoutes.index().url">
                <ActionBarLink external :href="download({ property, persuasive_invoice: persuasiveInvoice }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
                <ActionBarLink external :href="word({ property, persuasive_invoice: persuasiveInvoice }).url" label="Descargar Word" icon="attach"></ActionBarLink>
                <ConfirmAction bar icon="ban"
                    permission="treasury.persuasive_invoices.delete"
                    :label="persuasiveInvoice.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="persuasiveInvoice.deleted_at ? 'primary' : 'danger'"
                    message="¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, persuasive_invoice: persuasiveInvoice }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <div class="grid grid-cols-1 gap-gap md:grid-cols-2">
            <UiPanel title="Datos de la Factura Persuasiva">
                <UiDetails :items="invoiceDetails">
                    <template #status>
                        <StatusBadge
                            :label="persuasiveInvoice.deleted_at ? 'Anulada' : 'Activa'"
                            :variant="persuasiveInvoice.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </template>
                </UiDetails>
            </UiPanel>

            <UiPanel v-if="persuasiveInvoice.prior_years_amount" title="Años Anteriores">
                <UiDetails :items="priorYearsDetails"></UiDetails>
            </UiPanel>
        </div>
    </Layout>
</template>
