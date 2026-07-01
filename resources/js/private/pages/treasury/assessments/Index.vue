<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { formatCurrency, formatDecimal, formatDatetime } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

defineProps<{ assessments: LengthAwarePaginator<PropertyTaxAssessment> }>();

const routePrefixNested = 'private.treasury.properties.assessments';

const { state } = useTableState();
</script>

<template>
    <Layout title="Liquidaciones Predial">
        <template #actions>
            <ActionButtons
                enable-create
                enable-search
                disable-go-back
                @create="router.get(propertiesIndex({ to_route: routePrefixNested + '.create' }).url)"
                @search="router.reload({ data: { ...state, page: undefined } })"
            ></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-search" v-model="state.search" label="Buscar" type="search"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="assessments"
            empty-title="No hay liquidaciones para la búsqueda actual."
        >
            <template #headers>
                <th>Id</th>
                <th>Vigencia</th>
                <th class="text-end">Total Liquidación</th>
                <th class="text-end">Total Intereses</th>
                <th class="text-end">Días de Mora</th>
                <th class="text-end">Total Descuento Incentivo</th>
                <th class="text-end">Total Descuento Intereses</th>
                <th>Fecha Generación</th>
                <th>Fecha Modificación</th>
            </template>
            <template #rows="{ items }">
                <tr
                    v-for="assessment in items"
                    :key="assessment.id"
                    class="cursor-pointer"
                    @dblclick="router.get(show(assessment).url)"
                >
                    <td class="text-center">{{ assessment.id }}</td>
                    <td class="text-center">{{ assessment.fiscal_year }}</td>
                    <td class="text-end">{{ formatCurrency(assessment.total) }}</td>
                    <td class="text-end">{{ formatCurrency(assessment.total_interest) }}</td>
                    <td class="text-end">{{ formatDecimal(assessment.days_of_delay) }}</td>
                    <td class="text-end">{{ formatCurrency(assessment.total_incentive_discount) }}</td>
                    <td class="text-end">{{ formatCurrency(assessment.total_interest_discount) }}</td>
                    <td class="text-center">{{ formatDatetime(assessment.created_at) }}</td>
                    <td class="text-center">{{ formatDatetime(assessment.updated_at) }}</td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
