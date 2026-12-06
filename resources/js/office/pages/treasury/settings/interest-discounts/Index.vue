<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import ActiveToggle from '@/office/components/status/ActiveToggle.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { create, activeToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InterestDiscountController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxInterestDiscount } from '@/office/types/treasury/settings/PropertyTaxInterestDiscount';

defineProps<{ interestDiscounts: LengthAwarePaginator<PropertyTaxInterestDiscount> }>();

const { state } = useTableState({ applies_from_year: undefined, applies_to_year: undefined });

const { can } = usePermissions();
</script>

<template>
    <Layout title="Descuentos de Intereses">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.interest_discounts.manage')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-applies-from-year" v-model="state.applies_from_year" label="Vigencia inicial" type="number"></FilterField>
            <FilterField id="filter-applies-to-year" v-model="state.applies_to_year" label="Vigencia final" type="number"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="interestDiscounts"
            empty-title="No hay descuentos de intereses para los filtros actuales."
            empty-message="Ajusta los filtros o crea un nuevo descuento."
        >
            <template #headers>
                <th>Id</th>
                <th>Vigencia Inicial</th>
                <th>Vigencia Final</th>
                <th class="text-end">Valor</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="interestDiscount in items" :key="interestDiscount.id">
                    <td class="text-center">{{ interestDiscount.id }}</td>
                    <td class="text-center">{{ interestDiscount.applies_from_year ?? '—' }}</td>
                    <td class="text-center">{{ interestDiscount.applies_to_year ?? '—' }}</td>
                    <td class="text-end">{{ interestDiscount.value }}%</td>
                    <ActiveToggle
                        permission="treasury.interest_discounts.manage"
                        v-model="interestDiscount.is_active"
                        @update:model-value="router.patch(activeToggle(interestDiscount))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
