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
import { create, activeToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InterestDiscountController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxInterestDiscount } from '@/office/types/treasury/settings/PropertyTaxInterestDiscount';

defineProps<{ interestDiscounts: LengthAwarePaginator<PropertyTaxInterestDiscount> }>();

const { state } = useTableState({ applies_from_year: undefined, applies_to_year: undefined });

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'id', label: 'Id', align: 'center', fit: true },
    { key: 'applies_from_year', label: 'Vigencia Inicial', align: 'center', format: (value) => value ?? '—' },
    { key: 'applies_to_year', label: 'Vigencia Final', align: 'center', format: (value) => value ?? '—' },
    { key: 'value', label: 'Valor', align: 'right', format: (value) => `${value}%` },
    { key: 'status', label: 'Estado', fit: true },
];

function toggleActive(row: PropertyTaxInterestDiscount): void {
    row.is_active = !row.is_active;
    router.patch(activeToggle(row));
}
</script>

<template>
    <Layout title="Descuentos de Intereses">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.interest_discounts.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-applies-from-year" v-model="state.applies_from_year" label="Vigencia inicial" type="number"></FilterField>
            <FilterField id="filter-applies-to-year" v-model="state.applies_to_year" label="Vigencia final" type="number"></FilterField>
        </ResourceFilters>

        <UiTable
            fill
            :columns="columns"
            :rows="interestDiscounts.data"
            empty="No hay descuentos de intereses para los filtros actuales. Ajusta los filtros o crea un nuevo descuento."
        >
            <template #cell-status="{ row }">
                <UiStatusToggle
                    :model-value="row.is_active"
                    :disabled="!can('treasury.interest_discounts.manage')"
                    @update:model-value="toggleActive(row as PropertyTaxInterestDiscount)"
                ></UiStatusToggle>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="interestDiscounts"></PaginatorLinks>
    </Layout>
</template>
