<script setup lang="ts">
import { computed } from 'vue';
import { UiBadge, UiCheckbox, UiTable, type UiColumn } from '@ideal10/stylebook';
import { useAmountsPreview } from '@/shared/composables/useAmountsPreview';
import { formatCurrency } from '@/office/formatting';
import type { OutstandingYear } from '@/office/types/treasury/OutstandingYear';

const { years, requirePrescription = false } = defineProps<{
    years: OutstandingYear[];
    /** Only years that meet Estatuto Tributario art. 817's five-year term can be selected. */
    requirePrescription?: boolean;
}>();

const selected = defineModel<number[]>({ required: true });

const { isCurrent } = useAmountsPreview(
    'outstandingYears',
    () => selected.value,
    () => years.filter((year) => year.chosen).map((year) => year.fiscal_year),
);

const selectableYears = computed(() => years.filter((year) => !requirePrescription || year.prescribed));

const allSelected = computed(() => selectableYears.value.length > 0 && selected.value.length === selectableYears.value.length);

const selectedTotal = computed(() => years
    .filter((year) => selected.value.includes(year.fiscal_year))
    .reduce((sum, year) => sum + Number(year.total), 0));

function toggleAll(checked: boolean) {
    selected.value = checked ? selectableYears.value.map((year) => year.fiscal_year) : [];
}

const columns = computed<UiColumn[]>(() => [
    { key: 'fiscal_year', label: 'Vigencia' },
    { key: 'total_value', label: 'Impuesto y sobretasas', align: 'right' },
    { key: 'total_interest', label: 'Intereses', align: 'right' },
    { key: 'total', label: 'Total', align: 'right' },
    ...(requirePrescription ? [{ key: 'prescribed', label: 'Art. 817' }] : []),
]);

const rows = computed(() => years.map((year) => ({ ...year, id: year.fiscal_year })));

function toggleYear(year: number, checked: boolean) {
    selected.value = checked ? [...selected.value, year] : selected.value.filter((value) => value !== year);
}
</script>

<template>
    <UiTable :columns="columns" :rows="rows" row-key="fiscal_year" dense>
        <template #head-fiscal_year>
            <span class="inline-flex items-center gap-2">
                <UiCheckbox
                    aria-label="Seleccionar todas las vigencias"
                    :model-value="allSelected"
                    :disabled="selectableYears.length === 0"
                    @update:model-value="toggleAll(Boolean($event))"
                ></UiCheckbox>
                Vigencia
            </span>
        </template>
        <template #cell-fiscal_year="{ row }">
            <UiCheckbox
                :label="String(row.fiscal_year)"
                :model-value="selected.includes(row.fiscal_year)"
                :disabled="requirePrescription && !row.prescribed"
                @update:model-value="toggleYear(row.fiscal_year, Boolean($event))"
            ></UiCheckbox>
        </template>
        <template #cell-total_value="{ row }">{{ formatCurrency(Number(row.total_value)) }}</template>
        <template #cell-total_interest="{ row }">{{ formatCurrency(Number(row.total_interest)) }}</template>
        <template #cell-total="{ row }">{{ formatCurrency(Number(row.total)) }}</template>
        <template #cell-prescribed="{ row }">
            <UiBadge v-if="row.prescribed" tone="success" label="Prescrita"></UiBadge>
            <UiBadge v-else tone="neutral" label="Menos de 5 años"></UiBadge>
        </template>
        <template #foot>
            <tr>
                <td class="ui-table__td font-semibold">Total seleccionado</td>
                <td class="ui-table__td"></td>
                <td class="ui-table__td"></td>
                <td class="ui-table__td ui-table__cell--right font-semibold">{{ isCurrent ? formatCurrency(selectedTotal) : '—' }}</td>
                <td v-if="requirePrescription" class="ui-table__td"></td>
            </tr>
        </template>
    </UiTable>
</template>
