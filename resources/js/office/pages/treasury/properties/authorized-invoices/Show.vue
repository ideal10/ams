<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import AnnulAction from '@/office/components/actions/AnnulAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { download, annul, restore } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import { formatDate } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAuthorizedInvoice } from '@/office/types/treasury/PropertyTaxAuthorizedInvoice';
import authorizedInvoicesRoutes from '@/routes/office/treasury/authorized_invoices';
import propertyAuthorizedInvoicesRoutes from '@/routes/office/treasury/properties/authorized_invoices';

const { property, authorizedInvoice } = defineProps<{
    property: Property;
    authorizedInvoice: PropertyTaxAuthorizedInvoice;
}>();

const details = [
    { label: 'Consecutivo', value: authorizedInvoice.consecutive },
    { label: 'Vigencias', value: authorizedInvoice.years?.join(', ') },
    { label: 'Valor', value: formatCurrency(authorizedInvoice.amount) },
    { label: 'Vencimiento', value: formatDate(authorizedInvoice.due_date) },
    { label: 'Estado', key: 'status' },
];
</script>

<template>
    <Layout title="Factura Autorizada">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.authorized_invoices.create" :create-href="propertyAuthorizedInvoicesRoutes.create(property.id!).url" :back-href="propertyAuthorizedInvoicesRoutes.index(property.id!).url" :search-href="authorizedInvoicesRoutes.index().url">
                <ActionBarLink external :href="download({ property, authorized_invoice: authorizedInvoice }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
                <AnnulAction
                    v-if="!authorizedInvoice.paid_at"
                    permission="treasury.authorized_invoices.delete"
                    :annulled="!!authorizedInvoice.annulled_at"
                    :annul-href="annul({ property, authorized_invoice: authorizedInvoice }).url"
                    :restore-href="restore({ property, authorized_invoice: authorizedInvoice }).url"
                ></AnnulAction>
            </ActionButtons>
        </template>

        <UiPanel title="Datos de la Factura Autorizada">
            <UiDetails :items="details">
                <template #status>
                    <StatusBadge
                        :label="authorizedInvoice.annulled_at ? 'Anulada' : (authorizedInvoice.paid_at ? 'Pagada' : 'Activa')"
                        :variant="authorizedInvoice.annulled_at ? 'secondary' : (authorizedInvoice.paid_at ? 'primary' : 'success')"
                    ></StatusBadge>
                </template>
            </UiDetails>
        </UiPanel>
    </Layout>
</template>
