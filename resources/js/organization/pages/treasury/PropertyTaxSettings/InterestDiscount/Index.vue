<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import InlineToggle from '@/organization/Components/InlineToggle.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { PropertyTaxInterestDiscount } from '@/organization/types/treasury/property-tax-settings/PropertyTaxInterestDiscount';

const routePrefix = 'org.treasury.property_tax_settings.interest_discounts';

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

        <div id="filters" class="m-3 row w-25">
            <div class="col">
                <label class="col-form-label-sm" for="filter-applies-from-year">Vigencia inicial</label>
                <input class="form-control form-control-sm" type="number" id="filter-applies-from-year" v-model="filters.applies_from_year">
            </div>
            <div class="col">
                <label class="col-form-label-sm" for="filter-applies-to-year">Vigencia final</label>
                <input class="form-control form-control-sm" type="number" id="filter-applies-to-year" v-model="filters.applies_to_year">
            </div>
        </div>

        <Table :headers="['Id', 'Vigencia Inicial', 'Vigencia Final', 'Valor', 'Estado']">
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

        <PaginatorLinks :paginator="interestDiscounts"></PaginatorLinks>
    </Layout>
</template>
