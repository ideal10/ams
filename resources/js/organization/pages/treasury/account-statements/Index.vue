<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/organization/types/treasury/PropertyTaxAccountStatement';

const routePrefix = 'org.treasury.account_statements';
const propertiesRoutePrefix = 'org.treasury.properties';
const subRoutePrefix = 'org.treasury.properties.account_statements';

defineProps<{
    account_statements: LengthAwarePaginator<PropertyTaxAccountStatement>,
}>();
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(propertiesRoutePrefix + '.index', { to_route: subRoutePrefix + '.create' }))"
            ></ActionButtons>
        </template>

        <!--
        <div id="filters" class="m-3 row">
            <div class="col">
                <label class="col-form-label-sm" for="filter-search">Buscar</label>
                <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
            </div>
        </div>
        -->

        <Table :headers="['Id', 'Vigencias', 'Válido Hasta', 'Dirección IP', 'Fecha Generación', 'Fecha Modificación']">
            <template #rows>
                <tr v-for="account_statement in account_statements.data" :key="account_statement.id" @dblclick="router.get(route(subRoutePrefix + '.show', account_statement.id))">
                    <td class="text-center">{{ account_statement.id }}</td>
                    <td class="text-center">{{ account_statement.years.join(', ') }}</td>
                    <td class="text-center">{{ $print.dates.datetime(account_statement.valid_before) }}</td>
                    <td class="text-center">{{ $print.dates.datetime(account_statement.created_at) }}</td>
                    <td class="text-center">{{ $print.dates.datetime(account_statement.updated_at) }}</td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="account_statements"></PaginatorLinks>
    </Layout>
</template>
