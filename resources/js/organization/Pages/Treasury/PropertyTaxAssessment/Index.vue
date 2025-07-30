<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { PropertyTaxAssessment } from '@/organization/Types/Treasury/PropertyTaxAssessment';

const routePrefix = 'org.treasury.assessments';
const routePrefixNested = 'org.treasury.properties.assessments';

defineProps<{ assessments: LengthAwarePaginator<PropertyTaxAssessment> }>();

const filters = ref({
    search: route().queryParams.search || null,
});
</script>

<template>
    <Layout title="Liquidaciones Predial">
        <template #actions>
            <ActionButtons enable-create enable-search disable-go-back
                @create="router.get(route(routePrefixNested + '.create'))"
                @search="router.reload({ data: { ...filters, page: null } })"
            ></ActionButtons>
        </template>

        <div id="filters" class="m-3 row">
            <div class="col">
                <label class="col-form-label-sm" for="filter-search">Buscar</label>
                <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
            </div>
        </div>

        <Table :headers="['Id', 'Vigencia', 'Total Liquidación', 'Total Intereses', 'Días de Mora', 'Total Descuento Incentivo', 'Total Descuento Intereses', 'Estado', 'Fecha Generación', 'Fecha Modificación']">
            <template #rows>
                <tr v-for="assessment in assessments.data" :key="assessment.id" @dblclick="router.get(route(routePrefix + '.show', assessment.id))">
                    <td class="text-center">{{ assessment.id }}</td>
                    <td class="text-center">{{ assessment.fiscal_year }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total) }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total_interest) }}</td>
                    <td class="text-center">{{ $print.numbers.decimal(assessment.days_of_delay) }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total_incentive_discount) }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total_interest_discount) }}</td>
                    <td class="text-center">{{ assessment.state }}</td>
                    <td class="text-center">{{ $print.dates.datetime(assessment.created_at) }}</td>
                    <td class="text-center">{{ $print.dates.datetime(assessment.updated_at) }}</td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="assessments"></PaginatorLinks>
    </Layout>
</template>
