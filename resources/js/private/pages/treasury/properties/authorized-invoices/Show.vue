<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { download, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import { formatDate } from '@/private/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxAuthorizedInvoice } from '@/private/types/treasury/PropertyTaxAuthorizedInvoice';

const { property, authorizedInvoice } = defineProps<{
    property: Property;
    authorizedInvoice: PropertyTaxAuthorizedInvoice;
}>();
</script>

<template>
    <Layout title="Factura Autorizada">
        <template #actions>
            <ActionButtons>
                <a :href="download({ property, authorized_invoice: authorizedInvoice }).url" class="btn btn-outline-primary btn-sm">
                    Descargar PDF
                </a>
                <ConfirmAction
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
