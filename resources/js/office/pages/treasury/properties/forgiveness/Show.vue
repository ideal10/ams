<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { router, usePage } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import SettlementAssessmentsTable from '@/office/pages/treasury/properties/pieces/SettlementAssessmentsTable.vue';
import { download, downloadDocument, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxForgiveness } from '@/office/types/treasury/PropertyTaxForgiveness';
import forgivenessRoutes from '@/routes/office/treasury/forgiveness';
import propertyForgivenessRoutes from '@/routes/office/treasury/properties/forgiveness';

const { property, forgiveness } = defineProps<{
    property: Property;
    forgiveness: PropertyTaxForgiveness;
}>();

const page = usePage<{ errors: Record<string, string> }>();
</script>

<template>
    <Layout title="Prescripción">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.forgiveness.create" :create-href="propertyForgivenessRoutes.create(property.id!).url" :back-href="propertyForgivenessRoutes.index(property.id!).url" :search-href="forgivenessRoutes.index().url">
                <ActionBarLink external :href="download({ property, forgiveness }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
                <ActionBarLink external v-if="forgiveness.document_path" :href="downloadDocument({ property, forgiveness }).url" label="Descargar Soporte" icon="bi-paperclip"></ActionBarLink>
                <ConfirmAction bar :icon="'bi-slash-circle'"
                    permission="treasury.forgiveness.delete"
                    :label="forgiveness.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="forgiveness.deleted_at ? 'primary' : 'danger'"
                    message="Anular la prescripción reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, forgiveness }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la Prescripción</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ forgiveness.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ forgiveness.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Monto</dt>
                            <dd class="col-sm-7">{{ formatCurrency(forgiveness.amount) }}</dd>
                            <template v-if="forgiveness.resolution_number">
                                <dt class="col-sm-5">Resolución</dt>
                                <dd class="col-sm-7">{{ forgiveness.resolution_number }}</dd>
                            </template>
                            <dt class="col-sm-5">Documento soporte</dt>
                            <dd class="col-sm-7">{{ forgiveness.document_filename ?? '—' }}</dd>
                            <dt class="col-sm-5">Registrada</dt>
                            <dd class="col-sm-7">{{ formatDate(forgiveness.created_at) }} — {{ forgiveness.creator?.name ?? '—' }}</dd>
                            <dt class="col-sm-5">Comprobante contable</dt>
                            <dd class="col-sm-7">
                                <template v-if="forgiveness.financiero_sync_error">
                                    <span class="text-danger">{{ forgiveness.financiero_sync_error }}</span>
                                </template>
                                <template v-else-if="forgiveness.financiero_synced_at">
                                    No. {{ forgiveness.financiero_voucher_number ?? '—' }}
                                </template>
                                <template v-else>Pendiente</template>
                            </dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <StatusBadge
                                    :label="forgiveness.deleted_at ? 'Anulada' : 'Activa'"
                                    :variant="forgiveness.deleted_at ? 'secondary' : 'primary'"
                                ></StatusBadge>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <SettlementAssessmentsTable :assessments="forgiveness.assessments ?? []" :amount="forgiveness.amount"></SettlementAssessmentsTable>
    </Layout>
</template>
