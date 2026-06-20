<script setup lang="ts">
import { formatDecimal, formatFloat } from '@/private/formatting';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

const i18Key = 'treasury.property_tax_settings.property_tax_rate_setting_divisor';

const { assessment, type } = defineProps<{
    assessment: PropertyTaxAssessment;
    type: string;
}>();

const detail = assessment.details?.find(d => d.rate.type === type);
</script>

<template>
    <td class="text-center">{{ assessment.fiscal_year }}</td>
    <td class="text-end">{{ formatDecimal(assessment.record?.appraisal_value) }}</td>
    <td class="text-end">{{ formatFloat(detail?.rate.value) }} {{ $t(`${i18Key}.${detail?.rate.divisor.toString().replace('.', '_')}`) }}</td>
    <td class="text-end">{{ formatDecimal(detail?.value) }}</td>
    <td class="text-end">{{ formatDecimal(detail?.incentive_discount) }}</td>
    <td class="text-end">{{ formatDecimal(detail?.interest) }}</td>
    <td class="text-end">{{ formatDecimal(detail?.interest_discount) }}</td>
    <td class="text-end">{{ formatDecimal(detail?.total) }}</td>
</template>
