<script setup lang="ts">
import { computed } from 'vue';
import { UiAlert, UiButton, UiEmpty, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { useTableState } from '@/office/composables/useTableState';
import { show } from '@/actions/App/Office/Http/Controllers/Treasury/TaxpayerAccountController';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { FinancieroPostingOption, TaxpayerAccountRow } from '@/office/types/treasury/FinancieroPosting';

const props = defineProps<{
    accounts: LengthAwarePaginator<TaxpayerAccountRow>;
    taxTypes: FinancieroPostingOption[];
    /** Payments and documents received but not yet in these accounts. */
    unrecordedEvents: number;
}>();

const { state } = useTableState({ identification: undefined, tax_type: undefined });

const taxTypeOptions = computed(() => [
    { value: '', label: 'Todos' },
    ...props.taxTypes.map((option) => ({ value: String(option.value), label: option.label })),
]);

const columns: UiColumn[] = [
    { key: 'taxpayer_identification', label: 'Identificación' },
    { key: 'taxpayer_name', label: 'Contribuyente', format: (value: string | null) => value ?? '—' },
    { key: 'tax_type', label: 'Impuesto' },
    { key: 'balance', label: 'Saldo', align: 'right' },
    { key: 'actions', label: '', align: 'right', fit: true },
];
</script>

<template>
    <Layout title="Cuentas de contribuyentes">
        <UiAlert tone="info">
            Lo que cada contribuyente debe (saldo en contra) o tiene a favor por impuesto, según los cobros,
            pagos, abonos y prescripciones que registra AMS antes de contabilizarlos en Financiero.
        </UiAlert>

        <UiAlert v-if="unrecordedEvents > 0" tone="warning">
            Hay {{ unrecordedEvents }} movimiento(s) que aún no se han podido registrar en estas cuentas. El pago o
            documento sí quedó registrado; AMS lo reintenta automáticamente cada 15 minutos.
        </UiAlert>

        <ResourceFilters>
            <FilterField id="filter-identification" v-model="state.identification" label="Identificación"></FilterField>
            <UiSelect id="filter-tax-type" label="Impuesto" class="w-full sm:w-56" :options="taxTypeOptions" :model-value="state.tax_type ?? ''" @update:model-value="state.tax_type = $event === '' ? undefined : $event"></UiSelect>
        </ResourceFilters>

        <UiEmpty v-if="accounts.data.length === 0" title="Sin cuentas." text="Ajusta los filtros."></UiEmpty>

        <template v-else>
            <UiTable :columns="columns" :rows="accounts.data">
                <template #cell-balance="{ row }">
                    <span :class="Number(row.balance) < 0 ? 'text-primary' : ''">
                        {{ formatCurrency(row.balance) }}
                        <span v-if="Number(row.balance) < 0" class="text-note">(a favor)</span>
                    </span>
                </template>
                <template #cell-actions="{ row }">
                    <UiButton size="sm" label="Ver" :href="show(row.id).url"></UiButton>
                </template>
            </UiTable>

            <PaginatorLinks :paginator="accounts"></PaginatorLinks>
        </template>
    </Layout>
</template>
