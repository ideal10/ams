<script setup lang="ts">
import { UiPanel } from '@ideal10/stylebook';
import { formatCurrency } from '@/office/formatting';
import type { YearSummary } from '@/shared/types/AmountsPreview';

defineProps<{
    /** The document's own amounts by fiscal year. */
    rows: Record<number, YearSummary>;
    amount?: number;
}>();
</script>

<template>
    <UiPanel v-if="Object.keys(rows).length > 0" title="Liquidación de las vigencias" flush>
        <div class="ui-table-wrap">
            <table class="ui-table ui-table--raw">
                <thead class="ui-table__head">
                    <tr>
                        <th>Vigencia</th>
                        <th class="text-right">Impuesto y sobretasas</th>
                        <th class="text-right">Intereses</th>
                        <th class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, year) in rows" :key="year">
                        <td class="ui-table__td">{{ year }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(row.total_value) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(row.total_interest) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(row.total) }}</td>
                    </tr>
                </tbody>
                <tfoot class="ui-table__foot">
                    <tr class="font-bold">
                        <td colspan="3" class="ui-table__td text-right">Total</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(amount) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </UiPanel>
</template>
