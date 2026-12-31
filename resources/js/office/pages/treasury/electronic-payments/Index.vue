<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UiButton, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import { show } from '@/actions/App/Office/Http/Controllers/Treasury/ElectronicPaymentController';
import Layout from '@/office/layouts/Default.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import PaymentStatusBadge from '@/office/pages/treasury/electronic-payments/PaymentStatusBadge.vue';
import { useTableState } from '@/office/composables/useTableState';
import { formatCurrency, formatDatetime } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { ElectronicPaymentRow } from '@/office/types/treasury/ElectronicPayment';

type Option = { value: string; label: string };

defineProps<{
    payments: LengthAwarePaginator<ElectronicPaymentRow>;
    statuses: Option[];
    kinds: Option[];
}>();

const { state } = useTableState({ status: undefined, kind: undefined, from: undefined, to: undefined });

const columns: UiColumn[] = [
    { key: 'created_at', label: 'Fecha', format: (value) => formatDatetime(value) },
    { key: 'kind_label', label: 'Tipo' },
    { key: 'concept', label: 'Concepto', format: (value) => value ?? '—' },
    { key: 'payer', label: 'Predio / Contribuyente', format: (_, row) => row.cadastral_code ?? row.taxpayer ?? '—' },
    { key: 'ticket', label: 'Ticket', format: (value) => value ?? '—' },
    { key: 'amount', label: 'Valor', align: 'right', format: (value) => formatCurrency(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: 'Acción', fit: true },
];

function openPayment(row: ElectronicPaymentRow): void {
    router.get(show(row.id).url);
}
</script>

<template>
    <Layout title="Pagos en Línea">
        <ResourceFilters>
            <FilterField
                id="filter-search"
                v-model="state.search"
                label="Buscar"
                type="search"
                placeholder="Ticket, CUS, factura, código catastral o contribuyente"
            ></FilterField>
            <UiSelect
                id="filter-status"
                label="Estado"
                placeholder="Todos"
                class="w-full sm:w-56"
                :options="statuses"
                :model-value="state.status ?? ''"
                @update:model-value="state.status = $event === '' ? undefined : String($event)"
            ></UiSelect>
            <UiSelect
                id="filter-kind"
                label="Tipo"
                placeholder="Todos"
                class="w-full sm:w-56"
                :options="kinds"
                :model-value="state.kind ?? ''"
                @update:model-value="state.kind = $event === '' ? undefined : String($event)"
            ></UiSelect>
            <FilterField id="filter-from" v-model="state.from" label="Desde" type="date"></FilterField>
            <FilterField id="filter-to" v-model="state.to" label="Hasta" type="date"></FilterField>
        </ResourceFilters>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="payments.data"
            empty="No hay pagos en línea."
            @open="openPayment"
        >
            <template #cell-status="{ row }">
                <PaymentStatusBadge :status="row.status" :label="row.status_label"></PaymentStatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <UiButton size="sm" label="Ver" @click="openPayment(row)"></UiButton>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="payments"></PaginatorLinks>
    </Layout>
</template>
