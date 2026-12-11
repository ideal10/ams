<script setup lang="ts">
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { router, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AssessmentLiquidationTable from '@/office/pages/treasury/properties/pieces/AssessmentLiquidationTable.vue';
import { download, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';
import type { PropertyTaxInvoice } from '@/office/types/treasury/PropertyTaxInvoice';
import invoicesRoutes from '@/routes/office/treasury/invoices';
import propertyInvoicesRoutes from '@/routes/office/treasury/properties/invoices';

const { property, owners, invoice, lookups } = defineProps<{
    property: Property;
    owners: Array<PropertyOwner>;
    invoice: PropertyTaxInvoice;
    lookups: PropertyTaxModifierLookups;
}>();

const page = usePage<{ errors: Record<string, string> }>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Factura Predial">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.invoices.create" :create-href="propertyInvoicesRoutes.create(property.id!).url" :back-href="propertyInvoicesRoutes.index(property.id!).url" :search-href="invoicesRoutes.index().url">
                <ActionBarLink external :href="download({ property, invoice }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
                <ActionBarButton
                    v-if="!invoice.paid_at && can('treasury.invoices.delete')"
                    :label="invoice.deleted_at ? 'Restaurar' : 'Anular'"
                    :icon="invoice.deleted_at ? 'bi-arrow-counterclockwise' : 'bi-slash-circle'"
                    @click="router.patch(trashedToggle({ property, invoice }).url)"
                ></ActionBarButton>
            </ActionButtons>
        </template>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la Factura</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ invoice.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ invoice.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Total</dt>
                            <dd class="col-sm-7">{{ formatCurrency(invoice.amount) }}</dd>
                            <dt class="col-sm-5">Cargo administrativo</dt>
                            <dd class="col-sm-7">{{ formatCurrency(invoice.administrative_charge) }}</dd>
                            <dt class="col-sm-5">Fecha límite pago</dt>
                            <dd class="col-sm-7">{{ formatDate(invoice.due_date) }}</dd>
                            <dt class="col-sm-5">Fecha de pago</dt>
                            <dd class="col-sm-7">{{ invoice.paid_at ? formatDate(invoice.paid_at) : '—' }}</dd>
                            <dt class="col-sm-5">Generada</dt>
                            <dd class="col-sm-7">{{ formatDate(invoice.created_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <span v-if="invoice.paid_at" class="badge bg-success">Pagada</span>
                                <span v-else-if="invoice.deleted_at" class="badge bg-secondary">Anulada</span>
                                <span v-else class="badge bg-primary">Activa</span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos del Predio</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Cédula catastral</dt>
                            <dd class="col-sm-7">{{ property.cadastral_code }}</dd>
                            <dt class="col-sm-5">Matrícula inmobiliaria</dt>
                            <dd class="col-sm-7">{{ property.registration_number || '—' }}</dd>
                            <dt class="col-sm-5">Dirección</dt>
                            <dd class="col-sm-7">{{ property.latest_record?.address || '—' }}</dd>
                            <dt class="col-sm-5">Propietarios</dt>
                            <dd class="col-sm-7">
                                <div v-for="owner in owners" :key="owner.id">
                                    {{ owner.name }}
                                    <span class="text-muted small">{{ owner.identification_number }}</span>
                                </div>
                                <span v-if="!owners.length">—</span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <AssessmentLiquidationTable
            v-if="invoice.assessments?.length"
            :assessments="invoice.assessments"
            :lookups
            :selectable="false"
        ></AssessmentLiquidationTable>
    </Layout>
</template>
