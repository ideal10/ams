<script setup lang="ts">
import { ref, provide } from 'vue';
import { useI18n } from 'vue-i18n';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import Assessments from './Assessments.vue';
import AssessmentDetail from './AssessmentDetail.vue';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { PropertyTaxAssessment } from '@/organization/Types/Treasury/PropertyTaxAssessment';

const routePrefix = 'org.treasury.';
const i18Key = 'treasury.property_tax_settings.property_tax_rate_setting_type';

const { t } = useI18n();

const { assessments } = defineProps<{
    assessments: LengthAwarePaginator<PropertyTaxAssessment>,
    assessment_date: string
}>();

const rateTypes = ref<Set<string>>(new Set());

assessments.data.forEach(assessment => {
    assessment.details?.forEach(detail => {
        if (!rateTypes.value.has(detail.rate.type)) {
            rateTypes.value.add(detail.rate.type);
        }
    });
});

const tab = ref<string>('assessments');
</script>

<template>
    <Layout :title="`Crear Estado de Cuenta Predial`">
        <template #actions>
            <ActionButtons
            ></ActionButtons>
        </template>

        <div class="mb-3 px-3">
            <label class="form-label" for="assessment_date">Fecha Liquidación</label>
            <input class="form-control" type="text" id="assessment_date" disabled readonly
                :value="$print.dates.date(assessment_date)">
        </div>

        <ul class="nav nav-tabs">
            <li class="nav-item">
                <button class="nav-link" :class="{'active': tab === 'assessments'}" @click="tab = 'assessments'">
                    Liquidaciones
                </button>
            </li>

            <li v-for="type in rateTypes" class="nav-item" :key="type">
                <button class="nav-link" :class="{'active': tab === type}" @click="tab = type">
                    {{ t(`${i18Key}.${type}`) }} Detalle
                </button>
            </li>
        </ul>

        <Assessments v-if="tab === 'assessments'" :assessments :rateTypes></Assessments>
        <template v-for="type in rateTypes">
            <AssessmentDetail v-if="tab === type" :assessments :type></AssessmentDetail>
        </template>

        <LengthAwarePaginatorLinks :paginator="assessments"></LengthAwarePaginatorLinks>
    </Layout>
</template>
