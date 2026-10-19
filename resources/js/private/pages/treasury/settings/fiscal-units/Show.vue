<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { index } from '@/actions/App/Private/Http/Controllers/Treasury/FiscalUnitController';
import { activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/FiscalUnitValueController';
import { formatCurrency } from '@/private/formatting';
import type { FiscalUnit } from '@/private/types/treasury/settings/FiscalUnit';
import type { FiscalUnitValue } from '@/private/types/treasury/settings/FiscalUnitValue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{
    fiscalUnit: FiscalUnit;
    values: LengthAwarePaginator<FiscalUnitValue>;
}>();

const { state } = useTableState({ value_year: undefined });
</script>

<template>
    <Layout :title="`Unidad Monetaria: ${fiscalUnit.name}`">
        <template #actions>
            <ActionButtons enable-search @search="router.get(index())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.value_year" label="Vigencia" type="number"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="values"
            empty-title="No hay valores registrados."
        >
            <template #headers>
                <th>Id</th>
                <th>Vigencia</th>
                <th class="text-end">Valor</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="value in items" :key="value.id">
                    <td class="text-center">{{ value.id }}</td>
                    <td class="text-center">{{ value.applies_in_year }}</td>
                    <td class="text-end">{{ formatCurrency(value.value) }}</td>
                    <ActiveToggle
                        permission="treasury.fiscal_units.manage"
                        v-model="value.is_active"
                        @update:model-value="router.patch(activeToggle(value))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
