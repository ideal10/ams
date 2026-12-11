<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { download, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import { formatDate } from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxClearanceCertificate } from '@/office/types/treasury/PropertyTaxClearanceCertificate';
import clearanceCertificatesRoutes from '@/routes/office/treasury/clearance_certificates';
import propertyClearanceCertificatesRoutes from '@/routes/office/treasury/properties/clearance_certificates';

const { property, clearanceCertificate } = defineProps<{
    property: Property;
    clearanceCertificate: PropertyTaxClearanceCertificate;
}>();
</script>

<template>
    <Layout title="Paz y Salvo">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.clearance_certificates.create" :create-href="propertyClearanceCertificatesRoutes.create(property.id!).url" :back-href="propertyClearanceCertificatesRoutes.index(property.id!).url" :search-href="clearanceCertificatesRoutes.index().url">
                <ActionBarLink external :href="download({ property, clearance_certificate: clearanceCertificate }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
                <ConfirmAction bar :icon="'bi-slash-circle'"
                    permission="treasury.clearance_certificates.delete"
                    :label="clearanceCertificate.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="clearanceCertificate.deleted_at ? 'primary' : 'danger'"
                    message="¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, clearance_certificate: clearanceCertificate }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos del Paz y Salvo</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ clearanceCertificate.consecutive }}</dd>
                            <dt class="col-sm-5">Propósito</dt>
                            <dd class="col-sm-7">{{ clearanceCertificate.purpose ?? '—' }}</dd>
                            <dt class="col-sm-5">Recibo de caja</dt>
                            <dd class="col-sm-7">{{ clearanceCertificate.cash_receipt_number ?? '—' }}</dd>
                            <dt class="col-sm-5">Válido hasta</dt>
                            <dd class="col-sm-7">{{ formatDate(clearanceCertificate.valid_until) }}</dd>
                            <dt class="col-sm-5">Expedido</dt>
                            <dd class="col-sm-7">{{ formatDate(clearanceCertificate.created_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <StatusBadge
                                    :label="clearanceCertificate.deleted_at ? 'Anulado' : 'Activo'"
                                    :variant="clearanceCertificate.deleted_at ? 'secondary' : 'primary'"
                                ></StatusBadge>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </Layout>
</template>
