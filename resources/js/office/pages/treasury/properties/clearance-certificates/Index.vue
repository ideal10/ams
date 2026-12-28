<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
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

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'created_at', label: 'Fecha de Elaboración', format: (value) => formatDate(value) },
    { key: 'purpose', label: 'Propósito', format: (value) => value ?? '—' },
    { key: 'valid_until', label: 'Válido Hasta', format: (value) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: 'Acción', align: 'right' },
];
</script>

<template>
    <Layout title="Paz y Salvos">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="clearanceCertificatesRoutes.index().url" :enable-create="can('treasury.clearance_certificates.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <UiTable
            fill
            :columns="columns"
            :rows="clearanceCertificates.data"
            empty="Sin paz y salvos generados. Genera un nuevo paz y salvo para este predio."
        >
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.deleted_at ? 'Anulado' : 'Activo'"
                    :variant="row.deleted_at ? 'secondary' : 'primary'"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <span class="inline-flex items-center gap-1">
                    <UiButton size="sm" :href="show({ property, clearance_certificate: row }).url">Ver</UiButton>
                    <ConfirmAction
                        permission="treasury.clearance_certificates.delete"
                        :label="row.deleted_at ? 'Restaurar' : 'Anular'"
                        :variant="row.deleted_at ? 'primary' : 'danger'"
                        message="¿Confirmar?"
                        @confirm="router.patch(trashedToggle({ property, clearance_certificate: row }).url)"
                    ></ConfirmAction>
                </span>
            </template>
        </UiTable>

        <PaginatorLinks v-if="clearanceCertificates.data.length > 0" :paginator="clearanceCertificates"></PaginatorLinks>
    </Layout>
</template>
