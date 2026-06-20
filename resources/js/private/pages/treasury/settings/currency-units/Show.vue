<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import FilterField from '@/private/components/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { index } from '@/actions/App/Private/Http/Controllers/Treasury/CurrencyUnitController';
import { activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/CurrencyUnitValueController';
import { formatCurrency } from '@/private/formatting';
import type { CurrencyUnit } from '@/private/types/treasury/settings/CurrencyUnit';
import type { CurrencyUnitValue } from '@/private/types/treasury/settings/CurrencyUnitValue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{
    currencyUnit: CurrencyUnit;
    values: LengthAwarePaginator<CurrencyUnitValue>;
}>();

const { state } = useTableState({ value_year: undefined });
</script>

<template>
    <Layout :title="`Unidad Monetaria: ${currencyUnit.name}`">
        <template #actions>
            <ActionButtons enable-search @search="router.get(index().url)"></ActionButtons>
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
                        v-model="value.is_active"
                        @update:model-value="router.patch(activeToggle(value).url)"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
