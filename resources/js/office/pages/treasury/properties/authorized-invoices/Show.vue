<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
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
</script>

<template>
    <Layout title="Factura Autorizada">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.authorized_invoices.create" :create-href="propertyAuthorizedInvoicesRoutes.create(property.id!).url" :back-href="propertyAuthorizedInvoicesRoutes.index(property.id!).url" :search-href="authorizedInvoicesRoutes.index().url">
                <ActionBarLink external :href="download({ property, authorized_invoice: authorizedInvoice }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
                <ConfirmAction bar :icon="'bi-slash-circle'"
                    permission="treasury.authorized_invoices.delete"
                    :label="authorizedInvoice.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="authorizedInvoice.deleted_at ? 'primary' : 'danger'"
                    message="¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, authorized_invoice: authorizedInvoice }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la Factura Autorizada</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ authorizedInvoice.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ authorizedInvoice.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Valor</dt>
                            <dd class="col-sm-7">{{ formatCurrency(authorizedInvoice.amount) }}</dd>
                            <dt class="col-sm-5">Vencimiento</dt>
                            <dd class="col-sm-7">{{ formatDate(authorizedInvoice.due_date) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <StatusBadge
                                    :label="authorizedInvoice.deleted_at ? 'Anulada' : (authorizedInvoice.paid_at ? 'Pagada' : 'Activa')"
                                    :variant="authorizedInvoice.deleted_at ? 'secondary' : (authorizedInvoice.paid_at ? 'primary' : 'success')"
                                ></StatusBadge>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </Layout>
</template>
