<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/office/types/treasury/Property';
import accountStatementsRoutes from '@/routes/office/treasury/account_statements';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, account_statements } = defineProps<{
    property: Property;
    account_statements: LengthAwarePaginator<PropertyTaxAccountStatement>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="accountStatementsRoutes.index().url" :enable-create="can('treasury.account_statements.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="account_statements"
            empty-title="No hay estados de cuenta registrados."
        >
            <template #headers>
                <th>#</th>
                <th>Fecha de Elaboración</th>
                <th>Total</th>
                <th>Estado</th>
                <th>Acción</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="account_statement in items" :key="account_statement.id"
                    :class="{ 'opacity-60': account_statement.deleted_at }">
                    <td>{{ account_statement.consecutive }}</td>
                    <td>{{ formatDate(account_statement.created_at) }}</td>
                    <td>{{ formatCurrency(account_statement.total) }}</td>
                    <td>
                        <StatusBadge
                            :label="account_statement.deleted_at ? 'Anulado' : 'Activo'"
                            :variant="account_statement.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="ui-table__td">
                        <div class="flex justify-end gap-1">
                            <UiButton size="sm" label="Ver" :href="show({ property, account_statement }).url"></UiButton>
                            <UiButton size="sm" variant="primary" as="a" label="PDF" :href="download({ property, account_statement }).url"></UiButton>
                        </div>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
