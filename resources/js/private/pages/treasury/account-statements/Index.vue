<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import { formatDatetime } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/private/types/treasury/PropertyTaxAccountStatement';

defineProps<{
    account_statements: LengthAwarePaginator<PropertyTaxAccountStatement>;
}>();

const subRoutePrefix = 'private.treasury.properties.account_statements';
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons
                enable-create
                disable-go-back
                @create="router.get(propertiesIndex({ to_route: subRoutePrefix + '.create' }).url)"
            ></ActionButtons>
        </template>

        <ResourceTable
            :paginator="account_statements"
            empty-title="No hay estados de cuenta registrados."
        >
            <template #headers>
                <th>Id</th>
                <th>Vigencias</th>
                <th>Válido Hasta</th>
                <th>Dirección IP</th>
                <th>Fecha Generación</th>
                <th>Fecha Modificación</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="account_statement in items" :key="account_statement.id">
                    <td class="text-center">{{ account_statement.id }}</td>
                    <td class="text-center">{{ account_statement.years.join(', ') }}</td>
                    <td class="text-center">{{ formatDatetime(account_statement.valid_before) }}</td>
                    <td class="text-center">{{ account_statement.ip }}</td>
                    <td class="text-center">{{ formatDatetime(account_statement.created_at) }}</td>
                    <td class="text-center">{{ formatDatetime(account_statement.updated_at) }}</td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
