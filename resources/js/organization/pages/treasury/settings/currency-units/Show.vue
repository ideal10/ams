<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import InlineToggle from '@/organization/components/InlineToggle.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { CurrencyUnit } from '@/organization/types/treasury/settings/CurrencyUnit';
import type { CurrencyUnitValue } from '@/organization/types/treasury/settings/CurrencyUnitValue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const routePrefix = 'org.treasury.currency_units';
const routePrefixValues = 'org.treasury.currency_unit_values';

defineProps<{
    currencyUnit: CurrencyUnit,
    values: LengthAwarePaginator<CurrencyUnitValue>,
}>();

const filters = ref({
    value_year: route().queryParams.value_year || null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, values: null } });
}, { deep: true });
</script>

<template>
    <Layout :title="`Ver Unidad Monetaria '${currencyUnit.name}' (ID: ${currencyUnit.id})`">
        <template #actions>
            <ActionButtons enable-search
                @search="router.get(route(routePrefix + '.index'))"
            ></ActionButtons>
        </template>

        <h3 class="org-title-sm">Histórico de Valores</h3>

        <div id="filter-values" class="m-3 row">
            <div class="col-1">
                <label class="col-form-label-sm" for="filter-year">Vigencia</label>
                <input class="form-control form-control-sm" type="number" id="filter-year" v-model="filters.value_year">
            </div>
        </div>

        <Table :headers="['Id', 'Vigencia', 'Valor', 'Estado']">
            <template #rows>
                <tr v-for="value in values.data" :key="value.id">
                    <td class="text-center">{{ value.id }}</td>
                    <td class="text-center">{{ value.applies_in_year }}</td>
                    <td class="text-end">{{ $print.numbers.currency(value.value) }}</td>
                    <InlineToggle invert
                        v-model="value.is_trashed"
                        @update:model-value="router.patch(route(routePrefixValues + '.trashed_toggle', value.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>
        <PaginatorLinks :paginator="values"></PaginatorLinks>
    </Layout>
</template>
