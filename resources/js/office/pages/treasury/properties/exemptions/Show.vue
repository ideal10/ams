<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { router, usePage } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import SettlementAssessmentsTable from '@/office/pages/treasury/properties/pieces/SettlementAssessmentsTable.vue';
import { download, downloadDocument, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ExemptionController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import { exemptionKindLabels, type PropertyTaxExemption } from '@/office/types/treasury/PropertyTaxExemption';
import exemptionsRoutes from '@/routes/office/treasury/exemptions';
import propertyExemptionsRoutes from '@/routes/office/treasury/properties/exemptions';

const { property, exemption } = defineProps<{
    property: Property;
    exemption: PropertyTaxExemption;
}>();

const page = usePage<{ errors: Record<string, string> }>();
</script>

<template>
    <Layout :title="exemptionKindLabels[exemption.kind]">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.exemptions.create" :create-href="propertyExemptionsRoutes.create(property.id!).url" :back-href="propertyExemptionsRoutes.index(property.id!).url" :search-href="exemptionsRoutes.index().url">
                <ActionBarLink external :href="download({ property, exemption }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
                <ActionBarLink external v-if="exemption.document_path" :href="downloadDocument({ property, exemption }).url" label="Descargar Soporte" icon="bi-paperclip"></ActionBarLink>
                <ConfirmAction bar :icon="'bi-slash-circle'"
                    permission="treasury.exemptions.delete"
                    :label="exemption.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="exemption.deleted_at ? 'primary' : 'danger'"
                    message="Anular reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, exemption }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos del documento</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ exemption.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ exemption.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Monto</dt>
                            <dd class="col-sm-7">{{ formatCurrency(exemption.amount) }}</dd>
                            <template v-if="exemption.resolution_number">
                                <dt class="col-sm-5">Resolución</dt>
                                <dd class="col-sm-7">{{ exemption.resolution_number }}</dd>
                            </template>
                            <dt class="col-sm-5">Documento soporte</dt>
                            <dd class="col-sm-7">{{ exemption.document_filename ?? '—' }}</dd>
                            <dt class="col-sm-5">Tipo</dt>
                            <dd class="col-sm-7">{{ exemptionKindLabels[exemption.kind] }}</dd>
                            <dt class="col-sm-5">Registrado</dt>
                            <dd class="col-sm-7">{{ formatDate(exemption.created_at) }} — {{ exemption.creator?.name ?? '—' }}</dd>
                            <dt class="col-sm-5">Comprobante contable</dt>
                            <dd class="col-sm-7">
                                <template v-if="exemption.financiero_sync_error">
                                    <span class="text-danger">{{ exemption.financiero_sync_error }}</span>
                                </template>
                                <template v-else-if="exemption.financiero_synced_at">
                                    No. {{ exemption.financiero_voucher_number ?? '—' }}
                                </template>
                                <template v-else>Pendiente</template>
                            </dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <StatusBadge
                                    :label="exemption.deleted_at ? 'Anulado' : 'Activo'"
                                    :variant="exemption.deleted_at ? 'secondary' : 'primary'"
                                ></StatusBadge>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <SettlementAssessmentsTable :assessments="exemption.assessments ?? []" :amount="exemption.amount"></SettlementAssessmentsTable>
    </Layout>
</template>
