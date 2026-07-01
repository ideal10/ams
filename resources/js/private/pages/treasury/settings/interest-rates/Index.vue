<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { create, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/InterestRateController';
import { formatMonth, formatFloat } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { InterestRate } from '@/private/types/treasury/settings/InterestRate';

defineProps<{ interestRates: LengthAwarePaginator<InterestRate> }>();

const { state } = useTableState({ year: undefined, month: undefined });
</script>

<template>
    <Layout title="Tasas de Interés">
        <template #actions>
            <ActionButtons enable-create disable-go-back @create="router.get(create().url)"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.year" label="Año" type="number"></FilterField>
            <FilterField id="filter-month" v-model="state.month" label="Mes" type="number"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="interestRates"
            empty-title="No hay tasas de interés para los filtros actuales."
            empty-message="Ajusta los filtros o crea una nueva tasa de interés."
        >
            <template #headers>
                <th>Id</th>
                <th>Año</th>
                <th>Mes</th>
                <th class="text-end">Porcentaje Moratorio</th>
                <th class="text-end">Porcentaje Corriente</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="interestRate in items" :key="interestRate.id">
                    <td class="text-center">{{ interestRate.id }}</td>
                    <td class="text-center">{{ interestRate.applies_in_year }}</td>
                    <td>{{ interestRate.applies_in_month }} — {{ formatMonth(interestRate.applies_in_month) }}</td>
                    <td class="text-end">{{ formatFloat(interestRate.late_rate) }}%</td>
                    <td class="text-end">{{ formatFloat(interestRate.current_rate) }}%</td>
                    <ActiveToggle
                        v-model="interestRate.is_active"
                        @update:model-value="router.patch(activeToggle(interestRate).url)"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
