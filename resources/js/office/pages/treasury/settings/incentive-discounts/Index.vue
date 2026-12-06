<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import RowActions from '@/office/components/tables/RowActions.vue';
import ActiveToggle from '@/office/components/status/ActiveToggle.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { create, edit, activeToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController';
import { formatMonth, formatFloat } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxIncentiveDiscount } from '@/office/types/treasury/settings/PropertyTaxIncentiveDiscount';

defineProps<{ incentiveDiscounts: LengthAwarePaginator<PropertyTaxIncentiveDiscount> }>();

const { state } = useTableState({ applies_from_year: undefined });

const { can } = usePermissions();
</script>

<template>
    <Layout title="Descuentos Incentivo">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.incentive_discounts.manage')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.applies_from_year" label="Año" type="number"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="incentiveDiscounts"
            empty-title="No hay descuentos incentivo para los filtros actuales."
            empty-message="Ajusta los filtros o crea un nuevo descuento."
        >
            <template #headers>
                <th>Id</th>
                <th class="text-end">Valor</th>
                <th>Vigencia Inicial</th>
                <th>Vigencia Final</th>
                <th>Mes desde</th>
                <th>Mes hasta</th>
                <th>Acciones</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="discount in items" :key="discount.id">
                    <td class="text-center">{{ discount.id }}</td>
                    <td class="text-end">{{ formatFloat(discount.value) }}%</td>
                    <td class="text-center">{{ discount.applies_from_year }}</td>
                    <td class="text-center">{{ discount.applies_to_year ?? '—' }}</td>
                    <td class="text-center">{{ formatMonth(discount.applies_from_month) }}</td>
                    <td class="text-center">{{ formatMonth(discount.applies_to_month) }}</td>
                    <RowActions permission="treasury.incentive_discounts.manage" @edit="router.get(edit(discount))"></RowActions>
                    <ActiveToggle
                        permission="treasury.incentive_discounts.manage"
                        v-model="discount.is_active"
                        @update:model-value="router.patch(activeToggle(discount))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
