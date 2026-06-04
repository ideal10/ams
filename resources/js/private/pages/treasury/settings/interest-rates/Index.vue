<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import EmptyState from '@/private/components/EmptyState.vue';
import FilterField from '@/private/components/FilterField.vue';
import InlineToggle from '@/private/components/InlineToggle.vue';
import PageToolbar from '@/private/components/PageToolbar.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { InterestRate } from '@/private/types/treasury/settings/InterestRate';

const routePrefix = 'private.treasury.interest_rates';

defineProps<{ interestRates: LengthAwarePaginator<InterestRate> }>();

const filters = ref({
    year: route().queryParams.year || undefined,
    month: route().queryParams.month || undefined
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: undefined } });
}, { deep: true });
</script>

<template>
    <Layout title="Tasas de Interés">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <PageToolbar id="filters">
            <FilterField id="filter-year" v-model="filters.year" label="Año" type="number"></FilterField>
            <FilterField id="filter-month" v-model="filters.month" label="Mes" type="number"></FilterField>
        </PageToolbar>

        <EmptyState
            v-if="interestRates.data.length === 0"
            title="No hay tasas de interés para los filtros actuales."
            message="Ajusta los filtros o crea una nueva tasa de interés."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Año', 'Mes', 'Porcentaje Moratorio', 'Porcentaje Corriente', 'Estado']">
            <template #rows>
                <tr v-for="interestRate in interestRates.data" :key="interestRate.id">
                    <td class="text-center">{{ interestRate.id }}</td>
                    <td class="text-center">{{ interestRate.applies_in_year }}</td>
                    <td>{{ interestRate.applies_in_month }} - {{ $print.dates.month(interestRate.applies_in_month) }}</td>
                    <td class="text-end">{{ $print.numbers.float(interestRate.late_rate) }}%</td>
                    <td class="text-end">{{ $print.numbers.float(interestRate.current_rate) }}%</td>

                    <InlineToggle
                        v-model="interestRate.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', interestRate.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks v-if="interestRates.data.length > 0" :paginator="interestRates"></PaginatorLinks>
    </Layout>
</template>
