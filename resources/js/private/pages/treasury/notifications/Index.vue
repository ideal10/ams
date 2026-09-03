<script setup lang="ts">
import Layout from '@/private/layouts/PropertyTax.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { useTableState } from '@/private/composables/useTableState';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';

interface NotificationInvoice {
    id: string;
    consecutive: number;
    amount: number;
    years: number[];
    created_at: string;
    persuasive_invoice_generation_id: string | null;
    generation: { id: string; name: string | null } | null;
    property: {
        id: string;
        cadastral_code: string;
        latest_main_owner: { name: string; identification_number: string } | null;
        latest_record: { address: string } | null;
    } | null;
}

defineProps<{
    invoices: LengthAwarePaginator<NotificationInvoice>;
}>();

const { state } = useTableState();
</script>

<template>
    <Layout title="Notificaciones — Facturación Masiva">
        <ResourceFilters>
            <FilterField
                id="filter-search"
                v-model="state.search"
                label="Buscar"
                type="search"
                placeholder="Consecutivo, propietario, documento o código catastral"
            ></FilterField>
        </ResourceFilters>

        <ResourceTable :paginator="invoices" empty-title="No hay facturas para los filtros actuales.">
            <template #headers>
                <th>Resolución</th>
                <th>Código Catastral</th>
                <th>Propietario</th>
                <th>Documento</th>
                <th>Dirección</th>
                <th>Vigencias</th>
                <th>Total</th>
                <th>Fecha</th>
                <th>Origen</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.property?.cadastral_code }}</td>
                    <td>{{ invoice.property?.latest_main_owner?.name ?? '—' }}</td>
                    <td>{{ invoice.property?.latest_main_owner?.identification_number ?? '—' }}</td>
                    <td>{{ invoice.property?.latest_record?.address ?? '—' }}</td>
                    <td>{{ invoice.years.join(', ') }}</td>
                    <td>{{ formatCurrency(invoice.amount) }}</td>
                    <td>{{ formatDate(invoice.created_at) }}</td>
                    <td>
                        <StatusBadge
                            v-if="invoice.persuasive_invoice_generation_id === null"
                            label="Individual"
                            variant="secondary"
                        ></StatusBadge>
                        <span v-else>{{ invoice.generation?.name ?? invoice.generation?.id ?? '—' }}</span>
                    </td>
                    <td class="text-end">
                        <a
                            v-if="invoice.property"
                            class="btn btn-sm btn-outline-secondary"
                            :href="download({ property: invoice.property, persuasive_invoice: invoice }).url"
                        >PDF</a>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
