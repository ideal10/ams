<script setup lang="ts">
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { router, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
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

const page = usePage<{ errors: Record<string, string> }>();

const { property, owners, invoice, lookups } = defineProps<{
    property: Property;
    owners: Array<PropertyOwner>;
    invoice: PropertyTaxInvoice;
    lookups: PropertyTaxModifierLookups;
}>();


const { can } = usePermissions();

const invoiceDetails = [
    { label: 'Consecutivo', value: invoice.consecutive },
    { label: 'Vigencias', value: invoice.years?.join(', ') },
    { label: 'Total', value: formatCurrency(invoice.amount) },
    { label: 'Cargo administrativo', value: formatCurrency(invoice.administrative_charge) },
    { label: 'Fecha límite pago', value: formatDate(invoice.due_date) },
    { label: 'Fecha de pago', value: invoice.paid_at ? formatDate(invoice.paid_at) : '—' },
    { label: 'Generada', value: formatDate(invoice.created_at) },
    { label: 'Estado', key: 'status' },
];

const propertyDetails = [
    { label: 'Cédula catastral', value: property.cadastral_code },
    { label: 'Matrícula inmobiliaria', value: property.registration_number || '—' },
    { label: 'Dirección', value: property.latest_record?.address || '—' },
    { label: 'Propietarios', key: 'owners' },
];
</script>

<template>
    <Layout title="Factura Predial">
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.invoices.create" :create-href="propertyInvoicesRoutes.create(property.id!).url" :back-href="propertyInvoicesRoutes.index(property.id!).url" :search-href="invoicesRoutes.index().url">
                <ActionBarLink external :href="download({ property, invoice }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
                <ActionBarButton
                    v-if="!invoice.paid_at && can('treasury.invoices.delete')"
                    :label="invoice.deleted_at ? 'Restaurar' : 'Anular'"
                    :icon="invoice.deleted_at ? 'refresh' : 'ban'"
                    @click="router.patch(trashedToggle({ property, invoice }).url)"
                ></ActionBarButton>
            </ActionButtons>
        </template>


        <div class="grid grid-cols-1 gap-gap md:grid-cols-2">
            <UiPanel title="Datos de la Factura">
                <UiDetails :items="invoiceDetails">
                    <template #status>
                        <StatusBadge v-if="invoice.paid_at" label="Pagada" variant="success"></StatusBadge>
                        <StatusBadge v-else-if="invoice.deleted_at" label="Anulada"></StatusBadge>
                        <StatusBadge v-else label="Activa" variant="primary"></StatusBadge>
                    </template>
                </UiDetails>
            </UiPanel>
            <UiPanel title="Datos del Predio">
                <UiDetails :items="propertyDetails">
                    <template #owners>
                        <div v-for="owner in owners" :key="owner.id">
                            {{ owner.name }}
                            <span class="text-note text-muted">{{ owner.identification_number }}</span>
                        </div>
                        <span v-if="!owners.length">—</span>
                    </template>
                </UiDetails>
            </UiPanel>
        </div>

        <AssessmentLiquidationTable
            v-if="invoice.assessments?.length"
            :assessments="invoice.assessments"
            :lookups
            :selectable="false"
        ></AssessmentLiquidationTable>
    </Layout>
</template>
