<script setup lang="ts">
import { UiDetails, UiPanel } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import AssessmentDetailRow from '@/office/pages/treasury/properties/pieces/AssessmentDetailRow.vue';
import { formatCurrency } from '@/office/formatting';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';

const { assessment } = defineProps<{
    assessment: PropertyTaxAssessment;
    lookups: PropertyTaxModifierLookups;
}>();

const summary = [
    { label: 'Vigencia', value: assessment.fiscal_year },
    { label: 'Total intereses', value: formatCurrency(assessment.total_interest) },
    { label: 'Dto. incentivo', value: formatCurrency(assessment.total_incentive_discount) },
    { label: 'Dto. interés', value: formatCurrency(assessment.total_interest_discount) },
    { label: 'Total', value: formatCurrency(assessment.total), accent: true },
];
</script>

<template>
    <Layout title="Liquidación Predial">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <UiPanel :title="`Liquidación ${assessment.fiscal_year}`">
            <UiDetails :items="summary"></UiDetails>
        </UiPanel>

        <UiPanel v-if="assessment.details?.length" title="Conceptos" flush>
            <Table>
                <template #headers>
                    <th>Concepto</th>
                    <th class="text-right">Valor</th>
                    <th class="text-right">Interés</th>
                    <th class="text-right">Dto. interés</th>
                    <th class="text-right">Dto. incentivo</th>
                    <th class="text-right">Total</th>
                </template>
                <template #rows>
                    <AssessmentDetailRow
                        v-for="d in assessment.details"
                        :key="d.id"
                        :detail="d"
                        :lookups="lookups"
                    ></AssessmentDetailRow>
                </template>
            </Table>
        </UiPanel>
    </Layout>
</template>
