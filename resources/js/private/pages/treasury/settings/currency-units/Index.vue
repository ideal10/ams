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
import type { CurrencyUnit } from '@/private/types/treasury/settings/CurrencyUnit';

const routePrefix = 'private.treasury.currency_units';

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
            <ActionButtons disable-go-back></ActionButtons>
        </template>

        <PageToolbar id="filters">
            <FilterField id="filter-search" v-model="filters.search" label="Buscar" type="search"></FilterField>
        </PageToolbar>

        <EmptyState
            v-if="currencyUnits.data.length === 0"
            title="No hay unidades monetarias para la búsqueda actual."
            message="Ajusta la búsqueda o crea una nueva unidad monetaria."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Nombre', 'Valor Vigente', 'Estado']">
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

        <PaginatorLinks v-if="currencyUnits.data.length > 0" :paginator="currencyUnits"></PaginatorLinks>
    </Layout>
</template>
