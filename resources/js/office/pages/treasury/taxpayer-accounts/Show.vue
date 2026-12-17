<script setup lang="ts">
import { UiBadge, UiDetails, UiEmpty, UiPanel, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { index } from '@/actions/App/Office/Http/Controllers/Treasury/TaxpayerAccountController';
import { formatDate } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { LedgerLine, LedgerTransaction, TaxpayerAccountDetail } from '@/office/types/treasury/FinancieroPosting';

const { account } = defineProps<{
    account: TaxpayerAccountDetail;
    outstanding: LedgerLine[];
    transactions: LengthAwarePaginator<LedgerTransaction>;
}>();

const details = [
    { label: 'Contribuyente', value: account.taxpayer_name ?? '—' },
    { label: 'Identificación', value: account.taxpayer_identification },
    { label: 'Impuesto', value: account.tax_type },
    { label: 'Saldo', key: 'balance' },
    { label: 'Saldo a favor', value: formatCurrency(account.credit_balance) },
];

const outstandingColumns: UiColumn[] = [
    { key: 'fiscal_year', label: 'Vigencia' },
    { key: 'concept', label: 'Concepto' },
    { key: 'amount', label: 'Valor', align: 'right', format: (value: number | string) => formatCurrency(Number(value)) },
];

const transactionColumns: UiColumn[] = [
    { key: 'consecutive', label: 'Nro.' },
    { key: 'occurred_on', label: 'Fecha', format: (value: string) => formatDate(value) },
    { key: 'kind_label', label: 'Movimiento' },
    { key: 'notes', label: 'Detalle' },
    { key: 'amount', label: 'Valor', align: 'right', format: (value: number | string) => formatCurrency(Number(value)) },
];
</script>

<template>
    <Layout :title="`Cuenta ${account.taxpayer_identification} — ${account.tax_type}`">
        <template #actions>
            <ActionButtons :search-href="index().url"></ActionButtons>
        </template>

        <div class="grid gap-gap md:grid-cols-5">
            <UiPanel title="Cuenta" class="md:col-span-2">
                <UiDetails :items="details">
                    <template #balance>
                        <span :class="Number(account.balance) < 0 ? 'text-primary' : ''">
                            {{ formatCurrency(account.balance) }}
                            <span v-if="Number(account.balance) < 0" class="text-note">(a favor)</span>
                        </span>
                    </template>
                </UiDetails>
            </UiPanel>

            <UiPanel title="Saldo en contra por vigencia y concepto" class="md:col-span-3" flush>
                <UiTable v-if="outstanding.length" bare :columns="outstandingColumns" :rows="outstanding" :row-key="(entry: LedgerLine) => `${entry.fiscal_year}-${entry.period}-${entry.concept_code}-${entry.concept}`">
                    <template #cell-fiscal_year="{ row }">{{ row.fiscal_year ?? '—' }}<template v-if="row.period"> (período {{ row.period }})</template></template>
                    <template #cell-concept="{ row }">{{ row.concept }}<template v-if="row.concept_code"> ({{ row.concept_code }})</template></template>
                </UiTable>
                <UiEmpty v-else title="Nada pendiente."></UiEmpty>
            </UiPanel>
        </div>

        <UiEmpty v-if="transactions.data.length === 0" title="Sin movimientos."></UiEmpty>

        <template v-else>
            <UiTable :columns="transactionColumns" :rows="transactions.data">
                <template #cell-kind_label="{ row }">
                    {{ row.kind_label }}
                    <UiBadge v-if="row.reversed" tone="neutral" label="Reversado"></UiBadge>
                </template>
                <template #cell-notes="{ row }">
                    <div>{{ row.notes ?? '—' }}</div>
                    <ul class="text-note text-muted">
                        <li v-for="(line, position) in row.lines" :key="position">
                            {{ line.fiscal_year ?? '—' }}<template v-if="line.period"> (período {{ line.period }})</template> ·
                            {{ line.concept }}<template v-if="line.concept_code"> ({{ line.concept_code }})</template>: {{ formatCurrency(line.amount) }}
                        </li>
                    </ul>
                    <div v-if="row.created_by" class="text-note text-muted">Por {{ row.created_by }}</div>
                </template>
            </UiTable>

            <PaginatorLinks :paginator="transactions"></PaginatorLinks>
        </template>
    </Layout>
</template>
