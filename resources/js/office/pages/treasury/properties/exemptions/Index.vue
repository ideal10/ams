<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ExemptionController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { exemptionKindLabels, type PropertyTaxExemption, type PropertyTaxExemptionKind } from '@/office/types/treasury/PropertyTaxExemption';
import type { Property } from '@/office/types/treasury/Property';
import exemptionsRoutes from '@/routes/office/treasury/exemptions';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, exemptions } = defineProps<{
    property: Property;
    exemptions: LengthAwarePaginator<PropertyTaxExemption>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'kind', label: 'Tipo', format: (value) => exemptionKindLabels[value as PropertyTaxExemptionKind] },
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
    <Layout title="Exoneraciones y Exentos">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="exemptionsRoutes.index().url" :enable-create="can('treasury.exemptions.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <UiTable
            fill
            :columns="columns"
            :rows="exemptions.data"
            empty="Sin exoneraciones ni exentos registrados. Registra una nueva exoneración o exento para este predio."
        >
            <template #cell-support="{ row }">{{ row.resolution_number ?? row.document_filename ?? '—' }}</template>
            <template #cell-creator="{ row }">{{ row.creator?.name ?? '—' }}</template>
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.deleted_at ? 'Anulado' : 'Activo'"
                    :variant="row.deleted_at ? 'secondary' : 'primary'"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <span class="inline-flex items-center gap-1">
                    <UiButton size="sm" :href="show({ property, exemption: row }).url">Ver</UiButton>
                    <ConfirmAction
                        permission="treasury.exemptions.delete"
                        :label="row.deleted_at ? 'Restaurar' : 'Anular'"
                        :variant="row.deleted_at ? 'primary' : 'danger'"
                        message="Anular reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                        @confirm="router.patch(trashedToggle({ property, exemption: row }).url)"
                    ></ConfirmAction>
                </span>
            </template>
        </UiTable>

        <PaginatorLinks v-if="exemptions.data.length > 0" :paginator="exemptions"></PaginatorLinks>
    </Layout>
</template>
