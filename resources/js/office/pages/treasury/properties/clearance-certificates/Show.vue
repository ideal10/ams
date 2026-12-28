<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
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

const details = computed(() => [
    { label: 'Consecutivo', value: clearanceCertificate.consecutive },
    { label: 'Propósito', value: clearanceCertificate.purpose },
    { label: 'Recibo de caja', value: clearanceCertificate.cash_receipt_number },
    { label: 'Válido hasta', value: formatDate(clearanceCertificate.valid_until) },
    { label: 'Expedido', value: formatDate(clearanceCertificate.created_at) },
    { label: 'Estado', key: 'status' },
]);
</script>

<template>
    <Layout title="Paz y Salvo">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.clearance_certificates.create" :create-href="propertyClearanceCertificatesRoutes.create(property.id!).url" :back-href="propertyClearanceCertificatesRoutes.index(property.id!).url" :search-href="clearanceCertificatesRoutes.index().url">
                <ActionBarLink external :href="download({ property, clearance_certificate: clearanceCertificate }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
                <ConfirmAction bar icon="ban"
                    permission="treasury.clearance_certificates.delete"
                    :label="clearanceCertificate.deleted_at ? 'Restaurar' : 'Anular'"
                    :variant="clearanceCertificate.deleted_at ? 'primary' : 'danger'"
                    message="¿Confirmar?"
                    @confirm="router.patch(trashedToggle({ property, clearance_certificate: clearanceCertificate }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <UiPanel title="Datos del Paz y Salvo">
            <UiDetails :items="details">
                <template #status>
                    <StatusBadge
                        :label="clearanceCertificate.deleted_at ? 'Anulado' : 'Activo'"
                        :variant="clearanceCertificate.deleted_at ? 'secondary' : 'primary'"
                    ></StatusBadge>
                </template>
            </UiDetails>
        </UiPanel>
    </Layout>
</template>
