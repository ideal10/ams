<script setup lang="ts">
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton, UiPanel, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useClientTableState } from '@/office/composables/useClientTableState';
import { formatCurrency } from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import { show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AssessmentController';

const { property, assessments, preview } = defineProps<{
    property: Property;
    assessments: PropertyTaxAssessment[];
    preview?: boolean;
}>();

const { state, setSort, visibleRows } = useClientTableState(() => assessments, {
    searchText: (a) => String(a.fiscal_year),
    sortValues: {
        fiscal_year: (a) => Number(a.fiscal_year),
        total_interest: (a) => Number(a.total_interest),
        total_incentive_discount: (a) => Number(a.total_incentive_discount),
        total_interest_discount: (a) => Number(a.total_interest_discount),
        total: (a) => Number(a.total),
    },
});

const columns: UiColumn[] = [
    { key: 'fiscal_year', label: 'Vigencia', sortable: true },
    { key: 'total_interest', label: 'Total intereses', sortable: true, align: 'right', format: (value) => formatCurrency(value) },
    { key: 'total_incentive_discount', label: 'Dto. incentivo', sortable: true, align: 'right', format: (value) => formatCurrency(value) },
    { key: 'total_interest_discount', label: 'Dto. interés', sortable: true, align: 'right', format: (value) => formatCurrency(value) },
    { key: 'total', label: 'Total', sortable: true, align: 'right', format: (value) => formatCurrency(value) },
    { key: 'actions', label: '', fit: true },
];

const sort = computed(() => (state.value.sort ? { key: state.value.sort, direction: state.value.direction ?? 'asc' } : null));

function sortBy(next: { key: string; direction: 'asc' | 'desc' }): void {
    state.value.sort = next.key;
    state.value.direction = next.direction;
}

function openAssessment(row: PropertyTaxAssessment): void {
    if (row.id) {
        router.get(show({ assessment: String(row.id) }).url);
    }
}
</script>

<template>
    <Layout title="Liquidaciones Prediales">
        <UiPanel :title="`${preview ? 'Vista previa de liquidaciones' : 'Liquidaciones'} — ${property.cadastral_code}`" flush>
            <div class="flex flex-col gap-2 p-2">
                <ResourceFilters>
                    <FilterField id="filter-fiscal-year" v-model="state.search" label="Vigencia" type="search"></FilterField>
                </ResourceFilters>

                <UiTable
                    openable
                    row-key="fiscal_year"
                    :columns="columns"
                    :rows="visibleRows"
                    :sort="sort"
                    empty="No hay liquidaciones registradas. Ajusta la búsqueda de vigencia."
                    @sort="sortBy"
                    @open="openAssessment"
                >
                    <template #cell-total="{ value }">
                        <strong>{{ formatCurrency(value) }}</strong>
                    </template>
                    <template #cell-actions="{ row }">
                        <UiButton v-if="row.id" size="sm" label="Ver" @click="openAssessment(row)"></UiButton>
                    </template>
                </UiTable>
            </div>
        </UiPanel>
    </Layout>
</template>
