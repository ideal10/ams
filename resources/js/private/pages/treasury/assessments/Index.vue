<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

const routePrefix = 'private.treasury.assessments';
const routePrefixNested = 'private.treasury.properties.assessments';
const propertiesRoutePrefix = 'private.treasury.properties';

defineProps<{ assessments: LengthAwarePaginator<PropertyTaxAssessment> }>();

const filters = ref({
    search: route().queryParams.search || undefined,
});
</script>

<template>
    <Layout title="Liquidaciones Predial">
        <template #actions>
            <ActionButtons enable-create enable-search disable-go-back
                @create="router.get(route(propertiesRoutePrefix + '.index', { to_route: routePrefixNested + '.create' }))"
                @search="router.reload({ data: { ...filters, page: undefined } })"
            ></ActionButtons>
        </template>

        <div id="filters" class="m-3 row">
            <div class="col">
                <label class="col-form-label-sm" for="filter-search">Buscar</label>
                <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
            </div>
        </div>

        <Table :headers="['Id', 'Vigencia', 'Total Liquidación', 'Total Intereses', 'Días de Mora', 'Total Descuento Incentivo', 'Total Descuento Intereses', 'Fecha Generación', 'Fecha Modificación']">
            <template #rows>
                <tr v-for="assessment in assessments.data" :key="assessment.id" @dblclick="router.get(route(routePrefix + '.show', assessment.id))">
                    <td class="text-center">{{ assessment.id }}</td>
                    <td class="text-center">{{ assessment.fiscal_year }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total) }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total_interest) }}</td>
                    <td class="text-center">{{ $print.numbers.decimal(assessment.days_of_delay) }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total_incentive_discount) }}</td>
                    <td class="text-center">{{ $print.numbers.currency(assessment.total_interest_discount) }}</td>
                    <td class="text-center">{{ $print.dates.datetime(assessment.created_at) }}</td>
                    <td class="text-center">{{ $print.dates.datetime(assessment.updated_at) }}</td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="assessments"></PaginatorLinks>
    </Layout>
</template>
