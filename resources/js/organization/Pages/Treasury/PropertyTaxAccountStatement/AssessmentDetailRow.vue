<script lang="ts" setup>
import { useI18n } from 'vue-i18n';
import type { PropertyTaxAssessment } from '@/organization/Types/Treasury/PropertyTaxAssessment';

const i18Key = 'treasury.property_tax_settings.property_tax_rate_setting_divisor';

const { assessment, type } = defineProps<{
    assessment: PropertyTaxAssessment,
    type: string,
}>();

const detail = assessment.details?.find(d => d.rate.type === type);
</script>

<template>
    <td class="text-center">{{ assessment.fiscal_year }}</td>
    <td class="text-end">{{ $print.numbers.decimal(assessment.record?.appraisal_value) }}</td>
    <td class="text-end">{{ $print.numbers.float(detail?.rate.value) }} {{ $t(`${i18Key}.${detail?.rate.divisor.toString().replace('.', '_')}`) }}</td>
    <td class="text-end">{{ $print.numbers.decimal(detail?.value) }}</td>
    <td class="text-end">{{ $print.numbers.decimal(detail?.incentive_discount) }}</td>
    <td class="text-end">{{ $print.numbers.decimal(detail?.interest) }}</td>
    <td class="text-end">{{ $print.numbers.decimal(detail?.interest_discount) }}</td>
    <td class="text-end">{{ $print.numbers.decimal(detail?.total) }}</td>
</template>
