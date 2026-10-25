<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import ErrorAlert from '@/private/components/state/ErrorAlert.vue';
import SettlementAssessmentsTable from '@/private/pages/treasury/properties/pieces/SettlementAssessmentsTable.vue';
import { download, downloadDocument, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxForgiveness } from '@/private/types/treasury/PropertyTaxForgiveness';

const { property, forgiveness } = defineProps<{
    property: Property;
    forgiveness: PropertyTaxForgiveness;
}>();

const page = usePage<{ errors: Record<string, string> }>();
</script>

<template>
    <Layout title="Prescripción">
        <template #actions>
            <ActionButtons>
                <a :href="download({ property, forgiveness }).url" class="btn btn-outline-primary btn-sm">
                    Descargar PDF
                </a>
                <a v-if="forgiveness.document_path" :href="downloadDocument({ property, forgiveness }).url" class="btn btn-outline-secondary btn-sm ms-2">
                    Descargar Soporte
                </a>
                <ConfirmAction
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
