<script setup lang="ts">
import { formatCurrency } from '@/private/formatting';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

defineProps<{
    assessments: PropertyTaxAssessment[];
    amount?: number;
}>();
</script>

<template>
    <div v-if="assessments.length > 0" class="card">
        <div class="card-header">Liquidación de las vigencias</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>Vigencia</th>
                        <th class="text-end">Impuesto y sobretasas</th>
                        <th class="text-end">Intereses</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="assessment in assessments" :key="assessment.id">
                        <td>{{ assessment.fiscal_year }}</td>
                        <td class="text-end">{{ formatCurrency(assessment.total_value) }}</td>
                        <td class="text-end">{{ formatCurrency(assessment.total_interest) }}</td>
                        <td class="text-end">{{ formatCurrency(assessment.total) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="fw-bold">
                        <td colspan="3" class="text-end">Total</td>
                        <td class="text-end">{{ formatCurrency(amount) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</template>
