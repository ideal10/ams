<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import { formatCurrency, formatFloat, formatDecimal } from '@/private/formatting';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';
import type { PropertyTaxAssessmentDetail } from '@/private/types/treasury/PropertyTaxAssessmentDetail';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const { t } = useI18n();

defineProps<{
    assessment: PropertyTaxAssessment;
    details: LengthAwarePaginator<PropertyTaxAssessmentDetail>;
}>();
</script>

<template>
    <Layout :title="`Ver Liquidación Predial (ID: ${assessment.id}, Vigencia: ${assessment.fiscal_year})`">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <div class="mb-3 px-3 row">
            <div class="col">
                <label class="col-form-label" for="appraisal-value">Avalúo</label>
                <input class="form-control" type="text" id="appraisal-value" disabled readonly
                    :value="formatCurrency(assessment.record?.appraisal_value)">
            </div>
        </div>

        <h3 class="org-title-sm">Detalle</h3>

        <ResourceTable :paginator="details" empty-title="No hay detalles de liquidación.">
            <template #headers>
                <th>Id</th>
                <th>Tipo</th>
                <th class="text-end">Tasa</th>
                <th class="text-end">Divisor</th>
                <th class="text-end">Valor</th>
                <th class="text-end">Interés</th>
                <th class="text-end">Descuento Incentivo</th>
                <th class="text-end">Descuento Interés</th>
                <th class="text-end">Total</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="detail in items" :key="detail.id">
                    <td class="text-center">{{ detail.id }}</td>
                    <td class="text-center">{{ t(`treasury.property_tax_settings.property_tax_rate_setting_type.${detail.rate.type}`) }}</td>
                    <td class="text-end">{{ formatFloat(detail.rate.value) }}</td>
                    <td class="text-end">{{ formatDecimal(detail.rate.divisor) }}</td>
                    <td class="text-end">{{ formatCurrency(detail.value) }}</td>
                    <td class="text-end">{{ formatCurrency(detail.interest) }}</td>
                    <td class="text-end">{{ formatCurrency(detail.incentive_discount) }}</td>
                    <td class="text-end">{{ formatCurrency(detail.interest_discount) }}</td>
                    <td class="text-end">{{ formatCurrency(detail.total) }}</td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
