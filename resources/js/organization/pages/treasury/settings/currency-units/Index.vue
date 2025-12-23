<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import InlineToggle from '@/organization/components/InlineToggle.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { CurrencyUnit } from '@/organization/types/treasury/settings/CurrencyUnit';

const routePrefix = 'org.treasury.currency_units';

defineProps<{ currencyUnits: LengthAwarePaginator<CurrencyUnit> }>();

const filters = ref({
    search: route().queryParams.search || undefined
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: undefined } });
}, { deep: true });
</script>

<template>
    <Layout title="Unidades Monetarias">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <div id="filters" class="m-3 row w-25">
            <div class="col">
                <label class="col-form-label-sm" for="filter-search">Buscar</label>
                <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
            </div>
        </div>

        <Table :headers="['Id', 'Nombre', 'Valor Vigente', 'Estado']">
            <template #rows>
                <tr v-for="currencyUnit in currencyUnits.data" @dblclick="router.get(route(routePrefix + '.show', currencyUnit.id))" :key="currencyUnit.id">
                    <td class="text-center">{{ currencyUnit.id }}</td>
                    <td>{{ currencyUnit.name }}</td>
                    <td class="text-end">{{ $print.numbers.currency(currencyUnit.latest_value?.value) }}</td>
                    <InlineToggle invert
                        v-model="currencyUnit.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', currencyUnit.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="currencyUnits"></PaginatorLinks>
    </Layout>
</template>
