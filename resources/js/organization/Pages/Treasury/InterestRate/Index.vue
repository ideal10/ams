<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import TrashedToggle from '@/organization/Components/TrashedToggle.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { InterestRate } from '@/organization/Types/Treasury/InterestRate';

const routePrefix = 'org.treasury.interest_rates';

defineProps<{ interestRates: LengthAwarePaginator<InterestRate> }>();

const filters = ref({
    year: route().queryParams.year || null,
    month: route().queryParams.month || null
});
</script>

<template>
    <Layout title="Tasas de Interés">
        <template #actions>
            <ActionButtons enable-create enable-search disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
                @search="router.reload({ data: filters })"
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

                    <TrashedToggle
                        v-model="interestRate.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', interestRate.id))"
                    ></TrashedToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="interestRates"></PaginatorLinks>
    </Layout>
</template>
