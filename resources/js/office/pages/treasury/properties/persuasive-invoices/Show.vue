<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { router } from '@inertiajs/vue3';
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
</script>

<template>
    <Layout title="Factura Persuasiva">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.persuasive_invoices.create" :create-href="propertyPersuasiveInvoicesRoutes.create(property.id!).url" :back-href="propertyPersuasiveInvoicesRoutes.index(property.id!).url" :search-href="persuasiveInvoicesRoutes.index().url">
                <ActionBarLink external :href="download({ property, persuasive_invoice: persuasiveInvoice }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
                <ActionBarLink external :href="word({ property, persuasive_invoice: persuasiveInvoice }).url" label="Descargar Word" icon="bi-file-earmark-word"></ActionBarLink>
                <ConfirmAction bar :icon="'bi-slash-circle'"
                    permission="treasury.persuasive_invoices.delete"
                    :label="persuasiveInvoice.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="persuasiveInvoice.deleted_at ? 'primary' : 'danger'"
                    message="¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, persuasive_invoice: persuasiveInvoice }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la Factura Persuasiva</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ persuasiveInvoice.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ persuasiveInvoice.years.join(', ') }}</dd>
                            <dt class="col-sm-5">Total</dt>
                            <dd class="col-sm-7 fw-bold">{{ formatCurrency(persuasiveInvoice.amount) }}</dd>
                            <dt class="col-sm-5">Fecha de vencimiento</dt>
                            <dd class="col-sm-7">{{ formatDate(persuasiveInvoice.due_date) }}</dd>
                            <dt class="col-sm-5">Generada</dt>
                            <dd class="col-sm-7">{{ formatDate(persuasiveInvoice.created_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <StatusBadge
                                    :label="persuasiveInvoice.deleted_at ? 'Anulada' : 'Activa'"
                                    :variant="persuasiveInvoice.deleted_at ? 'secondary' : 'primary'"
                                ></StatusBadge>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>

            <div v-if="persuasiveInvoice.prior_years_amount" class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Años Anteriores</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <template v-if="persuasiveInvoice.prior_years_from && persuasiveInvoice.prior_years_to">
                                <dt class="col-sm-5">Vigencias</dt>
                                <dd class="col-sm-7">{{ persuasiveInvoice.prior_years_from }} – {{ persuasiveInvoice.prior_years_to }}</dd>
                            </template>
                            <dt class="col-sm-5">Total</dt>
                            <dd class="col-sm-7 fw-bold">{{ formatCurrency(persuasiveInvoice.prior_years_amount) }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </Layout>
</template>
