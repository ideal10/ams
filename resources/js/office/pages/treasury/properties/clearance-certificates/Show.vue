<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { computed } from 'vue';
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import AnnulAction from '@/office/components/actions/AnnulAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { download, annul, restore } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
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
                <AnnulAction
                    permission="treasury.clearance_certificates.delete"
                    :annulled="!!clearanceCertificate.annulled_at"
                    :annul-href="annul({ property, clearance_certificate: clearanceCertificate }).url"
                    :restore-href="restore({ property, clearance_certificate: clearanceCertificate }).url"
                ></AnnulAction>
            </ActionButtons>
        </template>

        <UiPanel title="Datos del Paz y Salvo">
            <UiDetails :items="details">
                <template #status>
                    <StatusBadge
                        :label="clearanceCertificate.annulled_at ? 'Anulado' : 'Activo'"
                        :variant="clearanceCertificate.annulled_at ? 'secondary' : 'primary'"
                    ></StatusBadge>
                </template>
            </UiDetails>
        </UiPanel>
    </Layout>
</template>
