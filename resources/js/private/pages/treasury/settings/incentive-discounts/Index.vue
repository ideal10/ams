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
import type { PropertyTaxIncentiveDiscount } from '@/private/types/treasury/settings/PropertyTaxIncentiveDiscount';

const routePrefix = 'private.treasury.property_tax_settings.incentive_discounts';

defineProps<{ incentiveDiscounts: LengthAwarePaginator<PropertyTaxIncentiveDiscount> }>();

const filters = ref({
    applies_from_year: route().queryParams.applies_from_year || undefined,
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: undefined } });
}, { deep: true });
</script>

<template>
    <Layout title="Descuentos Incentivo">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <PageToolbar id="filters">
            <FilterField id="filter-year" v-model="filters.applies_from_year" label="Año" type="number"></FilterField>
        </PageToolbar>

        <EmptyState
            v-if="incentiveDiscounts.data.length === 0"
            title="No hay descuentos incentivo para los filtros actuales."
            message="Ajusta los filtros o crea un nuevo descuento."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Valor', 'Vigencia Inicial', 'Vigencia Final', 'Mes desde', 'Mes hasta', 'Acciones', 'Estado']">
            <template #rows>
                <tr v-for="discount in incentiveDiscounts.data" :key="discount.id">
                    <td class="text-center">{{ discount.id }}</td>
                    <td class="text-end">{{ $print.numbers.float(discount.value) }}%</td>
                    <td class="text-center">{{ discount.applies_from_year }}</td>
                    <td class="text-center">{{ discount.applies_to_year ?? '—' }}</td>
                    <td class="text-center">{{ $print.dates.month(discount.applies_from_month) }}</td>
                    <td class="text-center">{{ $print.dates.month(discount.applies_to_month) }}</td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-secondary" @click="router.get(route(routePrefix + '.edit', discount.id))">
                            Editar
                        </button>
                    </td>
                    <InlineToggle invert
                        v-model="discount.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', discount.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks v-if="incentiveDiscounts.data.length > 0" :paginator="incentiveDiscounts"></PaginatorLinks>
    </Layout>
</template>
