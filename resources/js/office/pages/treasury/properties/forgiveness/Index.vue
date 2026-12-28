<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxForgiveness } from '@/office/types/treasury/PropertyTaxForgiveness';
import type { Property } from '@/office/types/treasury/Property';
import forgivenessRoutes from '@/routes/office/treasury/forgiveness';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, forgiveness } = defineProps<{
    property: Property;
    forgiveness: LengthAwarePaginator<PropertyTaxForgiveness>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'years', label: 'Vigencias', format: (value) => value?.join(', ') ?? '' },
    { key: 'amount', label: 'Monto', format: 'money' },
    { key: 'support', label: 'Soporte' },
    { key: 'created_at', label: 'Registrada', format: (value) => formatDate(value) },
    { key: 'creator', label: 'Por' },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '', align: 'right' },
];
</script>

<template>
    <Layout title="Prescripciones">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="forgivenessRoutes.index().url" :enable-create="can('treasury.forgiveness.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <UiTable
            fill
            :columns="columns"
            :rows="forgiveness.data"
            empty="Sin prescripciones registradas. Registra una nueva prescripción para este predio."
        >
            <template #cell-support="{ row }">{{ row.resolution_number ?? row.document_filename ?? '—' }}</template>
            <template #cell-creator="{ row }">{{ row.creator?.name ?? '—' }}</template>
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.deleted_at ? 'Anulada' : 'Activa'"
                    :variant="row.deleted_at ? 'secondary' : 'primary'"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <span class="inline-flex items-center gap-1">
                    <UiButton size="sm" :href="show({ property, forgiveness: row }).url">Ver</UiButton>
                    <ConfirmAction
                        permission="treasury.forgiveness.delete"
                        :label="row.deleted_at ? 'Restaurar' : 'Anular'"
                        :variant="row.deleted_at ? 'primary' : 'danger'"
                        message="Anular la prescripción reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                        @confirm="router.patch(trashedToggle({ property, forgiveness: row }).url)"
                    ></ConfirmAction>
                </span>
            </template>
        </UiTable>

        <PaginatorLinks v-if="forgiveness.data.length > 0" :paginator="forgiveness"></PaginatorLinks>
    </Layout>
</template>
