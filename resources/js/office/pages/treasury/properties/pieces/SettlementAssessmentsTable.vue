<script setup lang="ts">
import { UiPanel } from '@ideal10/stylebook';
import { formatCurrency } from '@/office/formatting';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';

defineProps<{
    assessments: PropertyTaxAssessment[];
    amount?: number;
}>();
</script>

<template>
    <UiPanel v-if="assessments.length > 0" title="Liquidación de las vigencias" flush>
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
                    <tr v-for="assessment in assessments" :key="assessment.id">
                        <td class="ui-table__td">{{ assessment.fiscal_year }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(assessment.total_value) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(assessment.total_interest) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(assessment.total) }}</td>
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
