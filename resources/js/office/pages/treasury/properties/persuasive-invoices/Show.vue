<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AnnulAction from '@/office/components/actions/AnnulAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { download, word, annul, restore } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';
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
                <AnnulAction
                    v-if="!persuasiveInvoice.paid_at"
                    permission="treasury.persuasive_invoices.delete"
                    :annulled="!!persuasiveInvoice.annulled_at"
                    :annul-href="annul({ property, persuasive_invoice: persuasiveInvoice }).url"
                    :restore-href="restore({ property, persuasive_invoice: persuasiveInvoice }).url"
                ></AnnulAction>
            </ActionButtons>
        </template>

        <div class="grid grid-cols-1 gap-gap md:grid-cols-2">
            <UiPanel title="Datos de la Factura Persuasiva">
                <UiDetails :items="invoiceDetails">
                    <template #status>
                        <StatusBadge
                            :label="persuasiveInvoice.annulled_at ? 'Anulada' : 'Activa'"
                            :variant="persuasiveInvoice.annulled_at ? 'secondary' : 'primary'"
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
