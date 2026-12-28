<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import { index as propertiesIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { formatDate, formatCurrency, formatMainOwner } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/office/types/treasury/Property';

const subRoutePrefix = 'office.treasury.properties.account_statements';

type AccountStatementWithProperty = PropertyTaxAccountStatement & { property?: Property };

defineProps<{
    account_statements: LengthAwarePaginator<AccountStatementWithProperty>;
}>();

const { state } = useTableState();


const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#', fit: true },
    { key: 'created_at', label: 'Fecha de Elaboración', format: (value) => formatDate(value) },
    { key: 'cadastral_code', label: 'Código Catastro', format: (_, row) => row.property?.cadastral_code ?? '—' },
    { key: 'owner', label: 'Contribuyente', format: (_, row) => formatMainOwner(row.property?.latest_main_owner) },
    { key: 'address', label: 'Dirección', format: (_, row) => row.property?.latest_record?.address ?? '—' },
    { key: 'total', label: 'Total', align: 'right', format: (value) => formatCurrency(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: 'Acción', fit: true },
];

function openStatement(row: AccountStatementWithProperty): void {
    if (row.property) {
        router.get(show({ property: row.property, account_statement: row }).url);
    }
}
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.account_statements.create')"
                @create="router.get(propertiesIndex({ mergeQuery: { to_route: subRoutePrefix + '.create' }}))"
            ></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField
                id="filter-search"
                v-model="state.search"
                label="Buscar"
                type="search"
                placeholder="Consecutivo, código catastral, contribuyente, documento o dirección"
            ></FilterField>
        </ResourceFilters>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="account_statements.data"
            empty="No hay estados de cuenta registrados."
            @open="openStatement"
        >
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.deleted_at ? 'Anulado' : 'Activo'"
                    :variant="row.deleted_at ? 'secondary' : 'primary'"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <div v-if="row.property" class="flex justify-end gap-1">
                    <UiButton size="sm" label="Ver" @click="openStatement(row)"></UiButton>
                    <UiButton size="sm" as="a" :href="download({ property: row.property, account_statement: row }).url" label="PDF"></UiButton>
                </div>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="account_statements"></PaginatorLinks>
    </Layout>
</template>
