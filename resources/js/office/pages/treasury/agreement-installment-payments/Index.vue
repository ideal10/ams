<script setup lang="ts">
import { UiAlert, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { formatDatetime } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

/** A Financiero agreement installment paid through eCollect, as AMS recorded it. */
interface AgreementInstallmentPayment {
    id: string;
    paid_at: string | null;
    ticket: string | null;
    agreement: number | null;
    installment: number | null;
    installments: number | null;
    taxpayer: string | null;
    cadastral_code: string | null;
    amount: string;
}

defineProps<{
    payments: LengthAwarePaginator<AgreementInstallmentPayment>;
}>();

const { state } = useTableState({ agreement: undefined, from: undefined, to: undefined });

const columns: UiColumn[] = [
    { key: 'paid_at', label: 'Fecha de pago', format: (value) => formatDatetime(value) },
    { key: 'ticket', label: 'Ticket eCollect', format: (value) => value ?? '—' },
    { key: 'agreement', label: 'Acuerdo', format: (value) => value ?? '—' },
    {
        key: 'installment',
        label: 'Cuota',
        format: (value, row) => `${value ?? '—'}${row.installments ? ` de ${row.installments}` : ''}`,
    },
    { key: 'taxpayer', label: 'Contribuyente', format: (value) => value ?? '—' },
    { key: 'cadastral_code', label: 'Código catastral', format: (value) => value ?? '—' },
    { key: 'amount', label: 'Valor', align: 'right', format: (value) => formatCurrency(value) },
];
</script>

<template>
    <Layout title="Cuotas de Acuerdo Pagadas en Línea">
        <UiAlert tone="info">
            Cuotas de acuerdos de pago de Financiero pagadas por eCollect. AMS solo registra el pago:
            cada una debe registrarse como abono del acuerdo en Financiero.
        </UiAlert>

        <ResourceFilters>
            <FilterField id="filter-agreement" v-model="state.agreement" label="Acuerdo" type="number" placeholder="Número de acuerdo"></FilterField>
            <FilterField id="filter-from" v-model="state.from" label="Desde" type="date"></FilterField>
            <FilterField id="filter-to" v-model="state.to" label="Hasta" type="date"></FilterField>
        </ResourceFilters>

        <UiTable
            fill
            :columns="columns"
            :rows="payments.data"
            empty="Sin cuotas de acuerdo pagadas en línea."
        ></UiTable>

        <PaginatorLinks :paginator="payments"></PaginatorLinks>
    </Layout>
</template>
