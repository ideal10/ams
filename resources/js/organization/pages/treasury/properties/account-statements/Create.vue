<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Layout from '@/organization/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import PropertyComponent from '@/organization/pages/treasury/properties/pieces/PropertyComponent.vue';
import Assessments from '@/organization/pages/treasury/properties/account-statements/pieces/Assessments.vue';
import AssessmentDetail from '@/organization/pages/treasury/properties/account-statements/pieces/AssessmentDetail.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/organization/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/organization/types/treasury/Property';
import type { PropertyRecord } from '@/organization/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/organization/types/treasury/PropertyOwner';

const routePrefix = 'org.treasury.';
const i18Key = 'treasury.property_tax_settings.property_tax_rate_setting_type';

const { t } = useI18n();

const { assessments } = defineProps<{
    assessments: LengthAwarePaginator<PropertyTaxAssessment>,
    property: Property,
    records: LengthAwarePaginator<PropertyRecord>,
    owners: LengthAwarePaginator<PropertyOwner>,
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

const tab = ref<string>('assessment');
const subtab = ref<string>('assessments');
</script>

<template>
    <Layout :title="`Crear Estado de Cuenta Predial`">
        <template #actions>
            <ActionButtons
            ></ActionButtons>
        </template>

        <ul class="nav nav-tabs">
            <li class="nav-item">
                <button class="nav-link" :class="{'active': tab === 'assessment'}" @click="tab = 'assessment'">
                    Liquidación
                </button>
            </li>

            <li class="nav-item">
                <button class="nav-link" :class="{'active': tab === 'property'}" @click="tab = 'property'">
                    Información Predio
                </button>
            </li>
        </ul>

        <template v-if="tab === 'assessment'">
            <div class="mb-3 px-3">
                <label class="form-label" for="assessment_date">Fecha</label>
                <input class="form-control" type="text" id="assessment_date" disabled readonly
                    :value="$print.dates.date(assessment_date)">
            </div>

            <ul class="nav nav-tabs">
                <li class="nav-item">
                    <button class="nav-link" :class="{'active': subtab === 'assessments'}" @click="subtab = 'assessments'">
                        Vigencias
                    </button>
                </li>

                <li v-for="type in rateTypes" class="nav-item" :key="type">
                    <button class="nav-link" :class="{'active': subtab === type}" @click="subtab = type">
                        {{ t(`${i18Key}.${type}`) }} Detalle
                    </button>
                </li>
            </ul>

            <Assessments v-if="subtab === 'assessments'" :assessments :rateTypes></Assessments>
            <template v-for="type in rateTypes">
                <AssessmentDetail v-if="subtab === type" :assessments :type></AssessmentDetail>
            </template>

            <LengthAwarePaginatorLinks :paginator="assessments"></LengthAwarePaginatorLinks>
        </template>

        <template v-if="tab === 'property'">
            <PropertyComponent :property :records :owners></PropertyComponent>
        </template>
    </Layout>
</template>
