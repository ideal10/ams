<script lang="ts" setup>
import { inject } from 'vue';
import { useI18n } from 'vue-i18n';
import Table from '@/shared/components/SimpleTable.vue';
import AssessmentDetailRow from './AssessmentDetailRow.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/organization/types/treasury/PropertyTaxAssessment';

const i18Key = 'treasury.property_tax_settings.property_tax_rate_setting_type';

const { t } = useI18n();

defineProps<{ assessments: LengthAwarePaginator<PropertyTaxAssessment>, type: string }>();
</script>

<template>
    <h3 class="org-title-sm">{{ t(`${i18Key}.${type}`) }}</h3>

    <Table :headers="['Vigencia', 'Avalúo', 'Tasa', 'Cobro', 'Descuento Incentivo', 'Interés', 'Descuento Interés', 'Total']">
        <template #rows>
            <tr v-for="assessment in assessments?.data" :key="assessment.id">
                <AssessmentDetailRow :assessment :type></AssessmentDetailRow>
            </tr>
        </template>
    </Table>
</template>
