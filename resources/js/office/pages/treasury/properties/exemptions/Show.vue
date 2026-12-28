<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import SettlementAssessmentsTable from '@/office/pages/treasury/properties/pieces/SettlementAssessmentsTable.vue';
import { download, downloadDocument, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ExemptionController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import { exemptionKindLabels, type PropertyTaxExemption } from '@/office/types/treasury/PropertyTaxExemption';
import exemptionsRoutes from '@/routes/office/treasury/exemptions';
import propertyExemptionsRoutes from '@/routes/office/treasury/properties/exemptions';

const page = usePage<{ errors: Record<string, string> }>();

const { property, exemption } = defineProps<{
    property: Property;
    exemption: PropertyTaxExemption;
}>();

const details = computed(() => [
    { label: 'Consecutivo', value: exemption.consecutive },
    { label: 'Vigencias', value: exemption.years?.join(', ') },
    { label: 'Monto', value: formatCurrency(exemption.amount) },
    ...(exemption.resolution_number ? [{ label: 'Resolución', value: exemption.resolution_number }] : []),
    { label: 'Documento soporte', value: exemption.document_filename },
    { label: 'Tipo', value: exemptionKindLabels[exemption.kind] },
    { label: 'Registrado', value: `${formatDate(exemption.created_at)} — ${exemption.creator?.name ?? '—'}` },
    { label: 'Comprobante contable', key: 'voucher' },
    { label: 'Estado', key: 'status' },
]);
</script>

<template>
    <Layout :title="exemptionKindLabels[exemption.kind]">
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.exemptions.create" :create-href="propertyExemptionsRoutes.create(property.id!).url" :back-href="propertyExemptionsRoutes.index(property.id!).url" :search-href="exemptionsRoutes.index().url">
                <ActionBarLink external :href="download({ property, exemption }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
                <ActionBarLink external v-if="exemption.document_path" :href="downloadDocument({ property, exemption }).url" label="Descargar Soporte" icon="attach"></ActionBarLink>
                <ConfirmAction bar icon="ban"
                    permission="treasury.exemptions.delete"
                    :label="exemption.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="exemption.deleted_at ? 'primary' : 'danger'"
                    message="Anular reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, exemption }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>


        <UiPanel title="Datos del documento">
            <UiDetails :items="details">
                <template #voucher>
                    <span v-if="exemption.financiero_sync_error" class="text-danger">{{ exemption.financiero_sync_error }}</span>
                    <template v-else-if="exemption.financiero_synced_at">No. {{ exemption.financiero_voucher_number ?? '—' }}</template>
                    <template v-else>Pendiente</template>
                </template>
                <template #status>
                    <StatusBadge
                        :label="exemption.deleted_at ? 'Anulado' : 'Activo'"
                        :variant="exemption.deleted_at ? 'secondary' : 'primary'"
                    ></StatusBadge>
                </template>
            </UiDetails>
        </UiPanel>

        <SettlementAssessmentsTable :assessments="exemption.assessments ?? []" :amount="exemption.amount"></SettlementAssessmentsTable>
    </Layout>
</template>
