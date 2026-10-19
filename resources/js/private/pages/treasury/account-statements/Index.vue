<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatDate, formatCurrency, formatMainOwner } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/private/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/private/types/treasury/Property';

type AccountStatementWithProperty = PropertyTaxAccountStatement & { property?: Property };

defineProps<{
    account_statements: LengthAwarePaginator<AccountStatementWithProperty>;
}>();

const { state } = useTableState();

const subRoutePrefix = 'private.treasury.properties.account_statements';

const { can } = usePermissions();
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.account_statements.create')"
                disable-go-back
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

        <ResourceTable
            :paginator="account_statements"
            empty-title="No hay estados de cuenta registrados."
        >
            <template #headers>
                <th>#</th>
                <th>Fecha de Elaboración</th>
                <th>Código Catastro</th>
                <th>Contribuyente</th>
                <th>Dirección</th>
                <th>Total</th>
                <th>Estado</th>
                <th>Acción</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="account_statement in items" :key="account_statement.id"
                    :class="{ 'table-secondary': account_statement.deleted_at }">
                    <td>{{ account_statement.consecutive }}</td>
                    <td>{{ formatDate(account_statement.created_at) }}</td>
                    <td>{{ account_statement.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ formatMainOwner(account_statement.property?.latest_main_owner) }}</td>
                    <td>{{ account_statement.property?.latest_record?.address ?? '—' }}</td>
                    <td>{{ formatCurrency(account_statement.total) }}</td>
                    <td>
                        <StatusBadge
                            :label="account_statement.deleted_at ? 'Anulado' : 'Activo'"
                            :variant="account_statement.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="account_statement.property">
                            <button
                                class="btn btn-sm btn-outline-secondary"
                                @click="router.get(show({ property: account_statement.property!, account_statement }).url)"
                            >Ver</button>
                            <a
                                :href="download({ property: account_statement.property!, account_statement }).url"
                                class="btn btn-sm btn-outline-primary ms-1"
                            >PDF</a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
