<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiStatusToggle, UiTable, type UiColumn } from '@ideal10/stylebook';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { create, edit, activeToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController';
import { formatMonth, formatFloat } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxIncentiveDiscount } from '@/office/types/treasury/settings/PropertyTaxIncentiveDiscount';

defineProps<{ incentiveDiscounts: LengthAwarePaginator<PropertyTaxIncentiveDiscount> }>();

const { state } = useTableState({ applies_from_year: undefined });

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'id', label: 'Id', align: 'center', fit: true },
    { key: 'value', label: 'Valor', align: 'right', format: (value) => `${formatFloat(value)}%` },
    { key: 'applies_from_year', label: 'Vigencia Inicial', align: 'center' },
    { key: 'applies_to_year', label: 'Vigencia Final', align: 'center', format: (value) => value ?? '—' },
    { key: 'applies_from_month', label: 'Mes desde', align: 'center', format: (value) => formatMonth(value) },
    { key: 'applies_to_month', label: 'Mes hasta', align: 'center', format: (value) => formatMonth(value) },
    { key: 'status', label: 'Estado', fit: true },
];

function openRow(row: PropertyTaxIncentiveDiscount): void {
    if (can('treasury.incentive_discounts.manage')) {
        router.get(edit(row));
    }
}

function toggleActive(row: PropertyTaxIncentiveDiscount): void {
    row.is_active = !row.is_active;
    router.patch(activeToggle(row));
}
</script>

<template>
    <Layout title="Descuentos Incentivo">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.incentive_discounts.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.applies_from_year" label="Año" type="number"></FilterField>
        </ResourceFilters>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="incentiveDiscounts.data"
            empty="No hay descuentos incentivo para los filtros actuales. Ajusta los filtros o crea un nuevo descuento."
            @open="openRow"
        >
            <template #cell-status="{ row }">
                <UiStatusToggle
                    :model-value="row.is_active"
                    :disabled="!can('treasury.incentive_discounts.manage')"
                    @update:model-value="toggleActive(row as PropertyTaxIncentiveDiscount)"
                ></UiStatusToggle>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="incentiveDiscounts"></PaginatorLinks>
    </Layout>
</template>
