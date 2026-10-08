<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import SortableHeader from '@/private/components/tables/SortableHeader.vue';
import { useClientTableState } from '@/private/composables/useClientTableState';
import { formatCurrency } from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';
import { show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController';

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
</script>

<template>
    <Layout title="Liquidaciones Prediales">
        <div class="card">
            <div class="card-header">
                {{ preview ? 'Vista previa de liquidaciones' : 'Liquidaciones' }} — {{ property.cadastral_code }}
            </div>

            <ResourceFilters>
                <FilterField id="filter-fiscal-year" v-model="state.search" label="Vigencia" type="search"></FilterField>
            </ResourceFilters>

            <ResourceTable
                :items="visibleRows"
                empty-title="No hay liquidaciones registradas."
                empty-message="Ajusta la búsqueda de vigencia."
            >
                <template #headers>
                    <SortableHeader column="fiscal_year" label="Vigencia" :current-sort="state.sort" :direction="state.direction" @sort="setSort"></SortableHeader>
                    <SortableHeader column="total_interest" label="Total intereses" :current-sort="state.sort" :direction="state.direction" @sort="setSort"></SortableHeader>
                    <SortableHeader column="total_incentive_discount" label="Dto. incentivo" :current-sort="state.sort" :direction="state.direction" @sort="setSort"></SortableHeader>
                    <SortableHeader column="total_interest_discount" label="Dto. interés" :current-sort="state.sort" :direction="state.direction" @sort="setSort"></SortableHeader>
                    <SortableHeader column="total" label="Total" :current-sort="state.sort" :direction="state.direction" @sort="setSort"></SortableHeader>
                    <th></th>
                </template>
                <template #rows="{ items }">
                    <tr v-for="a in items" :key="a.fiscal_year">
                        <td>{{ a.fiscal_year }}</td>
                        <td>{{ formatCurrency(a.total_interest) }}</td>
                        <td>{{ formatCurrency(a.total_incentive_discount) }}</td>
                        <td>{{ formatCurrency(a.total_interest_discount) }}</td>
                        <td class="fw-bold">{{ formatCurrency(a.total) }}</td>
                        <td>
                            <Link v-if="a.id" :href="show({ assessment: a.id }).url" class="btn btn-outline-primary btn-sm">
                                Ver
                            </Link>
                        </td>
                    </tr>
                </template>
            </ResourceTable>
        </div>
    </Layout>
</template>
