<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatCurrency, formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PersuasiveInvoice } from '@/private/types/treasury/PersuasiveInvoice';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';

defineProps<{
    persuasiveInvoices: LengthAwarePaginator<PersuasiveInvoice>;
    /** Whether the tenant generates persuasive invoices one property at a time. */
    manual_generation_enabled: boolean;
}>();

const { state } = useTableState();

const subRoutePrefix = 'private.treasury.properties.persuasive_invoices';

const { can } = usePermissions();
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <template #actions>
            <ActionButtons
                :enable-create="manual_generation_enabled && can('treasury.persuasive_invoices.create')"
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
            :paginator="persuasiveInvoices"
            empty-title="Sin facturas persuasivas registradas."
        >
            <template #headers>
                <th>#</th>
                <th>Predio</th>
                <th>Vigencias</th>
                <th>Valor</th>
                <th>Generada</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id" :class="{ 'table-secondary': invoice.deleted_at }">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ invoice.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(invoice.amount) }}</td>
                    <td>{{ formatDate(invoice.created_at) }}</td>
                    <td>
                        <StatusBadge
                            :label="invoice.deleted_at ? 'Anulada' : 'Activa'"
                            :variant="invoice.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="invoice.property">
                            <Link :href="show({ property: invoice.property!, persuasive_invoice: invoice }).url" class="btn btn-sm btn-outline-secondary">
                                Ver
                            </Link>
                            <a :href="download({ property: invoice.property!, persuasive_invoice: invoice }).url" class="btn btn-sm btn-outline-primary ms-1">
                                PDF
                            </a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
