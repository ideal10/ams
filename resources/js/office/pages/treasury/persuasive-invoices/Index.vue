<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { formatCurrency, formatDate, formatMainOwner, formatYears } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PersuasiveInvoice } from '@/office/types/treasury/PersuasiveInvoice';
import { index as propertiesIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';

defineProps<{
    persuasiveInvoices: LengthAwarePaginator<PersuasiveInvoice>;
    /** Whether the tenant generates persuasive invoices one property at a time. */
    manual_generation_enabled: boolean;
}>();

const { state } = useTableState();

const subRoutePrefix = 'office.treasury.properties.persuasive_invoices';

const { can } = usePermissions();
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <template #actions>
            <ActionButtons
                :enable-create="manual_generation_enabled && can('treasury.persuasive_invoices.create')"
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
                <th>Fecha de Elaboración</th>
                <th>Código Catastro</th>
                <th>Contribuyente</th>
                <th>Dirección</th>
                <th>Vigencias</th>
                <th>Valor</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id" :class="{ 'table-secondary': invoice.deleted_at }">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ formatDate(invoice.created_at) }}</td>
                    <td>{{ invoice.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ formatMainOwner(invoice.property?.latest_main_owner) }}</td>
                    <td>{{ invoice.property?.latest_record?.address ?? '—' }}</td>
                    <td class="small text-muted text-nowrap">{{ formatYears(invoice.years) }}</td>
                    <td>{{ formatCurrency(invoice.amount) }}</td>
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
