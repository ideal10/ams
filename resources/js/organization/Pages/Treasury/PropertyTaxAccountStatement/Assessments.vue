<script lang="ts" setup>
import { inject } from 'vue';
import { useI18n } from 'vue-i18n';
import Table from '@/shared/Components/SimpleTable.vue';
import type { Ref } from 'vue';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { PropertyTaxAssessment } from '@/organization/Types/Treasury/PropertyTaxAssessment';

const i18Key = 'treasury.property_tax_settings.property_tax_rate_setting_type';

const { t } = useI18n();

const { assessments, rateTypes } = defineProps<{
    assessments: LengthAwarePaginator<PropertyTaxAssessment>,
    rateTypes: Set<string>
}>();
const additionalHeaders: Array<string> = [];

rateTypes?.forEach(type => {
    let translatedType = t(`${i18Key}.${type}`);

    additionalHeaders.push(`${translatedType}`);
});
</script>

<template>
    <h3 class="org-title-sm">Liquidaciones</h3>

    <Table :headers="['Vigencia', 'Días de mora', 'Avalúo'].concat(additionalHeaders).concat(['Total Descuento', 'Total Interés', 'Total Descuento Interés', 'Total'])">
        <template #rows>
            <tr v-for="assessment in assessments?.data" :key="assessment.id">
                <td class="text-center">{{ assessment.fiscal_year }}</td>
                <td class="text-end">{{ $print.numbers.decimal(assessment.days_of_delay) }}</td>
                <td class="text-end">{{ $print.numbers.decimal(assessment.record?.appraisal_value) }}</td>
                <template v-for="detail in assessment.details" :key="detail.id">
                    <td class="text-end">{{ $print.numbers.decimal(detail.total) }}</td>
                </template>
                <td class="text-end">{{ $print.numbers.decimal(assessment.total_incentive_discount) }}</td>
                <td class="text-end">{{ $print.numbers.decimal(assessment.total_interest) }}</td>
                <td class="text-end">{{ $print.numbers.decimal(assessment.total_interest_discount) }}</td>
                <td class="text-end">{{ $print.numbers.decimal(assessment.total) }}</td>
            </tr>
        </template>
    </Table>
</template>
