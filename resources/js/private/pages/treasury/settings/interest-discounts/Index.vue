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
import type { PropertyTaxInterestDiscount } from '@/private/types/treasury/settings/PropertyTaxInterestDiscount';

const routePrefix = 'private.treasury.property_tax_settings.interest_discounts';

defineProps<{ interestDiscounts: LengthAwarePaginator<PropertyTaxInterestDiscount> }>();

const filters = ref({
    applies_from_year: route().queryParams.applies_from_year || undefined,
    applies_to_year: route().queryParams.applies_to_year || undefined,
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: undefined } });
}, { deep: true });
</script>

<template>
    <Layout title="Descuentos de Intereses">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <PageToolbar id="filters">
            <FilterField id="filter-applies-from-year" v-model="filters.applies_from_year" label="Vigencia inicial" type="number"></FilterField>
            <FilterField id="filter-applies-to-year" v-model="filters.applies_to_year" label="Vigencia final" type="number"></FilterField>
        </PageToolbar>

        <EmptyState
            v-if="interestDiscounts.data.length === 0"
            title="No hay descuentos de intereses para los filtros actuales."
            message="Ajusta los filtros o crea un nuevo descuento."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Vigencia Inicial', 'Vigencia Final', 'Valor', 'Estado']">
            <template #rows>
                <tr v-for="interestDiscount in interestDiscounts.data" :key="interestDiscount.id">
                    <td class="text-center">{{ interestDiscount.id }}</td>
                    <td class="text-center">{{ interestDiscount.applies_from_year ?? 'N/A' }}</td>
                    <td class="text-center">{{ interestDiscount.applies_to_year ?? 'N/A' }}</td>
                    <td class="text-end">{{ interestDiscount.value }}%</td>
                    <InlineToggle invert
                        v-model="interestDiscount.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', interestDiscount.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks v-if="interestDiscounts.data.length > 0" :paginator="interestDiscounts"></PaginatorLinks>
    </Layout>
</template>
