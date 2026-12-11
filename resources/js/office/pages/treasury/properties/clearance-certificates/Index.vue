<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxClearanceCertificate } from '@/office/types/treasury/PropertyTaxClearanceCertificate';
import type { Property } from '@/office/types/treasury/Property';
import clearanceCertificatesRoutes from '@/routes/office/treasury/clearance_certificates';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, clearanceCertificates } = defineProps<{
    property: Property;
    clearanceCertificates: LengthAwarePaginator<PropertyTaxClearanceCertificate>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Paz y Salvos">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="clearanceCertificatesRoutes.index().url" :enable-create="can('treasury.clearance_certificates.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="clearanceCertificates"
            empty-title="Sin paz y salvos generados"
            empty-message="Genera un nuevo paz y salvo para este predio."
        >
            <template #headers>
                <th>#</th>
                <th>Fecha de Elaboración</th>
                <th>Propósito</th>
                <th>Válido Hasta</th>
                <th>Estado</th>
                <th>Acción</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="certificate in items" :key="certificate.id"
                    :class="{ 'table-secondary': certificate.deleted_at }">
                    <td>{{ certificate.consecutive }}</td>
                    <td>{{ formatDate(certificate.created_at) }}</td>
                    <td>{{ certificate.purpose ?? '—' }}</td>
                    <td>{{ formatDate(certificate.valid_until) }}</td>
                    <td>
                        <StatusBadge
                            :label="certificate.deleted_at ? 'Anulado' : 'Activo'"
                            :variant="certificate.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link :href="show({ property, clearance_certificate: certificate }).url" class="btn btn-sm btn-outline-secondary me-1">
                            Ver
                        </Link>
                        <ConfirmAction
                            permission="treasury.clearance_certificates.delete"
                            :label="certificate.deleted_at ? 'Restaurar' : 'Anular'"
                            :variant="certificate.deleted_at ? 'primary' : 'danger'"
                            message="¿Confirmar?"
                            @confirm="router.patch(trashedToggle({ property, clearance_certificate: certificate }).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
