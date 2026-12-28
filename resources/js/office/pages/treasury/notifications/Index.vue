<script setup lang="ts">
import { UiButton, UiEmpty, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { useTableState } from '@/office/composables/useTableState';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';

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

const columns: UiColumn[] = [
    { key: 'consecutive', label: 'Resolución' },
    { key: 'cadastral_code', label: 'Código Catastral' },
    { key: 'owner', label: 'Propietario' },
    { key: 'identification', label: 'Documento' },
    { key: 'address', label: 'Dirección' },
    { key: 'years', label: 'Vigencias' },
    { key: 'amount', label: 'Total', format: (value: number) => formatCurrency(value) },
    { key: 'created_at', label: 'Fecha', format: (value: string) => formatDate(value) },
    { key: 'origin', label: 'Origen' },
    { key: 'actions', label: '', align: 'right', fit: true },
];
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

        <UiEmpty v-if="invoices.data.length === 0" title="No hay facturas para los filtros actuales." text="Ajusta los filtros."></UiEmpty>

        <template v-else>
            <UiTable :columns="columns" :rows="invoices.data">
                <template #cell-cadastral_code="{ row }">{{ row.property?.cadastral_code }}</template>
                <template #cell-owner="{ row }">{{ row.property?.latest_main_owner?.name ?? '—' }}</template>
                <template #cell-identification="{ row }">{{ row.property?.latest_main_owner?.identification_number ?? '—' }}</template>
                <template #cell-address="{ row }">{{ row.property?.latest_record?.address ?? '—' }}</template>
                <template #cell-years="{ row }">{{ row.years.join(', ') }}</template>
                <template #cell-origin="{ row }">
                    <StatusBadge
                        v-if="row.persuasive_invoice_generation_id === null"
                        label="Individual"
                        variant="secondary"
                    ></StatusBadge>
                    <span v-else>{{ row.generation?.name ?? row.generation?.id ?? '—' }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <UiButton
                        v-if="row.property"
                        size="sm"
                        as="a"
                        label="PDF"
                        :href="download({ property: row.property, persuasive_invoice: row }).url"
                    ></UiButton>
                </template>
            </UiTable>

            <PaginatorLinks :paginator="invoices"></PaginatorLinks>
        </template>
    </Layout>
</template>
