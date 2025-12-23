<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import InlineToggle from '@/organization/components/InlineToggle.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { InterestRate } from '@/organization/types/treasury/settings/InterestRate';

const routePrefix = 'org.treasury.interest_rates';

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

        <div id="filters" class="m-3 row w-25">
            <div class="col">
                <label class="col-form-label-sm" for="filter-year">Año</label>
                <input class="form-control form-control-sm" type="number" id="filter-year" v-model="filters.year">
            </div>

            <div class="col">
                <label class="col-form-label-sm" for="filter-month">Mes</label>
                <input class="form-control form-control-sm" type="number" id="filter-month" v-model="filters.month">
            </div>
        </div>

        <Table :headers="['Id', 'Año', 'Mes', 'Porcentaje Moratorio', 'Porcentaje Corriente', 'Estado']">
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

        <PaginatorLinks :paginator="interestRates"></PaginatorLinks>
    </Layout>
</template>
