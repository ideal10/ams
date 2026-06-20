<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import FilterField from '@/private/components/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { show, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/CurrencyUnitController';
import { formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { CurrencyUnit } from '@/private/types/treasury/settings/CurrencyUnit';

defineProps<{ currencyUnits: LengthAwarePaginator<CurrencyUnit> }>();

const { state } = useTableState();
</script>

<template>
    <Layout title="Unidades Monetarias">
        <template #actions>
            <ActionButtons disable-go-back></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-search" v-model="state.search" label="Buscar" type="search"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="currencyUnits"
            empty-title="No hay unidades monetarias para la búsqueda actual."
            empty-message="Ajusta la búsqueda o crea una nueva unidad monetaria."
        >
            <template #headers>
                <th>Id</th>
                <th>Nombre</th>
                <th class="text-end">Valor Vigente</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr
                    v-for="currencyUnit in items"
                    :key="currencyUnit.id"
                    class="cursor-pointer"
                    @dblclick="router.get(show(currencyUnit).url)"
                >
                    <td class="text-center">{{ currencyUnit.id }}</td>
                    <td>{{ currencyUnit.name }}</td>
                    <td class="text-end">{{ formatCurrency(currencyUnit.latest_value?.value) }}</td>
                    <ActiveToggle
                        v-model="currencyUnit.is_active"
                        @update:model-value="router.patch(activeToggle(currencyUnit).url)"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
