<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import InlineToggle from '@/organization/Components/InlineToggle.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { PropertyTaxAssessment } from '@/organization/types/treasury/PropertyTaxAssessment';
import type { PropertyTaxAssessmentDetail } from '@/organization/types/treasury/PropertyTaxAssessmentDetail';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';

const routePrefix = 'org.treasury.assessments';

defineProps<{
    assessment: PropertyTaxAssessment,
    details: LengthAwarePaginator<PropertyTaxAssessmentDetail>,
}>();

const filters = ref({
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, details: null } });
}, { deep: true });
</script>

<template>
    <Layout :title="`Ver Liquidación Predial (ID: ${assessment.id}, Vigencia: ${assessment.fiscal_year})`">
        <template #actions>
            <ActionButtons enable-search
                @search="router.get(route(routePrefix + '.index'))"
            ></ActionButtons>
        </template>

        <div class="mb-3 px-3 row">
            <div class="col">
                <label class="col-form-label" for="registration_number">Avaluo</label>
                <input class="form-control" type="text" id="registration_number" disabled readonly
                    :value="$print.numbers.currency(assessment.record?.appraisal_value)">
            </div>
        </div>

        <h3 class="org-title-sm">Detalle</h3>

        <div id="filter-values" class="m-3 row">
            <div class="col-1">
            </div>
        </div>

        <Table :headers="['Id', 'Tipo', 'Tasa', 'Divisor', 'Valor', 'Interés', 'Descuento Incentivo', 'Descuento Interés', 'Total']">
            <template #rows>
                <tr v-for="detail in details.data" :key="detail.id">
                    <td class="text-center">{{ detail.id }}</td>
                    <td class="text-center">{{ $t(`treasury.property_tax_settings.property_tax_rate_setting_type.${detail.rate.type}`) }}</td>
                    <td class="text-end">{{ $print.numbers.float(detail.rate.value) }}</td>
                    <td class="text-end">{{ $print.numbers.decimal(detail.rate.divisor) }}</td>
                    <td class="text-end">{{ $print.numbers.currency(detail.value) }}</td>
                    <td class="text-end">{{ $print.numbers.currency(detail.interest) }}</td>
                    <td class="text-end">{{ $print.numbers.currency(detail.incentive_discount) }}</td>
                    <td class="text-end">{{ $print.numbers.currency(detail.interest_discount) }}</td>
                    <td class="text-end">{{ $print.numbers.currency(detail.total) }}</td>
                </tr>
            </template>
        </Table>
        <PaginatorLinks :paginator="details"></PaginatorLinks>
    </Layout>
</template>
