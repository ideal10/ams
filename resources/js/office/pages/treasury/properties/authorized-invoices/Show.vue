<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { download, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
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
                <ConfirmAction bar icon="ban"
                    permission="treasury.authorized_invoices.delete"
                    :label="authorizedInvoice.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="authorizedInvoice.deleted_at ? 'primary' : 'danger'"
                    message="¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, authorized_invoice: authorizedInvoice }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <UiPanel title="Datos de la Factura Autorizada">
            <UiDetails :items="details">
                <template #status>
                    <StatusBadge
                        :label="authorizedInvoice.deleted_at ? 'Anulada' : (authorizedInvoice.paid_at ? 'Pagada' : 'Activa')"
                        :variant="authorizedInvoice.deleted_at ? 'secondary' : (authorizedInvoice.paid_at ? 'primary' : 'success')"
                    ></StatusBadge>
                </template>
            </UiDetails>
        </UiPanel>
    </Layout>
</template>
