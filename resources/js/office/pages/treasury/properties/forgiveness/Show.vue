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
import { download, downloadDocument, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxForgiveness } from '@/office/types/treasury/PropertyTaxForgiveness';
import forgivenessRoutes from '@/routes/office/treasury/forgiveness';
import propertyForgivenessRoutes from '@/routes/office/treasury/properties/forgiveness';

const page = usePage<{ errors: Record<string, string> }>();

const { property, forgiveness } = defineProps<{
    property: Property;
    forgiveness: PropertyTaxForgiveness;
}>();

const details = computed(() => [
    { label: 'Consecutivo', value: forgiveness.consecutive },
    { label: 'Vigencias', value: forgiveness.years?.join(', ') },
    { label: 'Monto', value: formatCurrency(forgiveness.amount) },
    ...(forgiveness.resolution_number ? [{ label: 'Resolución', value: forgiveness.resolution_number }] : []),
    { label: 'Documento soporte', value: forgiveness.document_filename },
    { label: 'Registrada', value: `${formatDate(forgiveness.created_at)} — ${forgiveness.creator?.name ?? '—'}` },
    { label: 'Comprobante contable', key: 'voucher' },
    { label: 'Estado', key: 'status' },
]);
</script>

<template>
    <Layout title="Prescripción">
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.forgiveness.create" :create-href="propertyForgivenessRoutes.create(property.id!).url" :back-href="propertyForgivenessRoutes.index(property.id!).url" :search-href="forgivenessRoutes.index().url">
                <ActionBarLink external :href="download({ property, forgiveness }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
                <ActionBarLink external v-if="forgiveness.document_path" :href="downloadDocument({ property, forgiveness }).url" label="Descargar Soporte" icon="attach"></ActionBarLink>
                <ConfirmAction bar icon="ban"
                    permission="treasury.forgiveness.delete"
                    :label="forgiveness.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="forgiveness.deleted_at ? 'primary' : 'danger'"
                    message="Anular la prescripción reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, forgiveness }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>


        <UiPanel title="Datos de la Prescripción">
            <UiDetails :items="details">
                <template #voucher>
                    <span v-if="forgiveness.financiero_sync_error" class="text-danger">{{ forgiveness.financiero_sync_error }}</span>
                    <template v-else-if="forgiveness.financiero_synced_at">No. {{ forgiveness.financiero_voucher_number ?? '—' }}</template>
                    <template v-else>Pendiente</template>
                </template>
                <template #status>
                    <StatusBadge
                        :label="forgiveness.deleted_at ? 'Anulada' : 'Activa'"
                        :variant="forgiveness.deleted_at ? 'secondary' : 'primary'"
                    ></StatusBadge>
                </template>
            </UiDetails>
        </UiPanel>

        <SettlementAssessmentsTable :assessments="forgiveness.assessments ?? []" :amount="forgiveness.amount"></SettlementAssessmentsTable>
    </Layout>
</template>
