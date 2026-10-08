<script setup lang="ts">
import { computed, ref } from 'vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { formatCurrency, formatFloat } from '@/private/formatting';
import { buildCapAndMinValueLines, buildRateExplanationLines, buildRateValueLabel, rateSettingTypeLabels } from '@/private/formatting/propertyTaxModifiers';
import type { PropertyTaxModifierLookups } from '@/private/formatting/propertyTaxModifiers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';
import type { PropertyTaxAssessmentDetail } from '@/private/types/treasury/PropertyTaxAssessmentDetail';

const { assessments, lookups } = defineProps<{
    assessments: LengthAwarePaginator<PropertyTaxAssessment>;
    lookups: PropertyTaxModifierLookups;
}>();

const hoveredInfo = ref<{ title: string; lines: string[] } | null>(null);
const infoPopoverPos = ref({ x: 0, y: 0 });

function showInfo(e: MouseEvent, title: string, lines: string[]) {
    hoveredInfo.value = { title, lines };
    infoPopoverPos.value = { x: e.clientX + 14, y: e.clientY - 8 };
}

function hideInfo() {
    hoveredInfo.value = null;
}

function showCapPopover(e: MouseEvent, detail: PropertyTaxAssessmentDetail) {
    showInfo(e, 'Topes aplicados', buildCapAndMinValueLines(detail));
}

function showRatePopover(e: MouseEvent, detail: PropertyTaxAssessmentDetail) {
    showInfo(e, 'Por qué esta tarifa', buildRateExplanationLines(detail, lookups));
}

function formatRateValueWithDivisor(detail: PropertyTaxAssessmentDetail): string {
    return buildRateValueLabel(detail.concept_rate, formatFloat);
}

const selectedYears = ref<number[]>([]);

function toggleYear(year: number) {
    const idx = selectedYears.value.indexOf(year);
    if (idx === -1) {
        selectedYears.value.push(year);
    } else {
        selectedYears.value.splice(idx, 1);
    }
}

const allSelected = computed(() =>
    assessments.data.length > 0 && assessments.data.every(a => selectedYears.value.includes(a.fiscal_year)),
);

function toggleAll() {
    selectedYears.value = allSelected.value ? [] : assessments.data.map(a => a.fiscal_year);
}

const selectedTotals = computed(() => {
    const selected = assessments.data.filter(a => selectedYears.value.includes(a.fiscal_year));

    return {
        count: selected.length,
        interest: selected.reduce((sum, a) => sum + Number(a.total_interest), 0),
        interestDiscount: selected.reduce((sum, a) => sum + Number(a.total_interest_discount), 0),
        incentiveDiscount: selected.reduce((sum, a) => sum + Number(a.total_incentive_discount), 0),
        total: selected.reduce((sum, a) => sum + Number(a.total), 0),
    };
});

function formatSelectedTotal(value: number): string {
    return selectedYears.value.length === 0 ? '—' : formatCurrency(value);
}
</script>

<template>
    <div class="card-pub p-3 mb-3 assessment-totals-card">
        <div class="row g-3">
            <div class="col-6 col-md">
                <label class="field-label mb-1">Vigencias seleccionadas</label>
                <div class="fw-medium fs-5">{{ selectedTotals.count || '—' }}</div>
            </div>
            <div class="col-6 col-md">
                <label class="field-label mb-1">Intereses</label>
                <div class="fw-medium fs-5">{{ formatSelectedTotal(selectedTotals.interest) }}</div>
            </div>
            <div class="col-6 col-md">
                <label class="field-label mb-1">Desc. interés</label>
                <div class="fw-medium fs-5">{{ formatSelectedTotal(selectedTotals.interestDiscount) }}</div>
            </div>
            <div class="col-6 col-md">
                <label class="field-label mb-1">Desc. incentivo</label>
                <div class="fw-medium fs-5">{{ formatSelectedTotal(selectedTotals.incentiveDiscount) }}</div>
            </div>
            <div class="col-6 col-md">
                <label class="field-label mb-1">Total a pagar</label>
                <div class="fw-bold fs-5 total-cell">{{ formatSelectedTotal(selectedTotals.total) }}</div>
            </div>
        </div>
    </div>

    <div class="table-pub-wrapper assessment-liquidation-table">
        <div class="table-responsive">
            <table class="table table-pub table-hover align-middle">
                <thead>
                    <tr>
                        <th style="width: 2.25rem;">
                            <input
                                type="checkbox"
                                class="form-check-input"
                                :checked="allSelected"
                                @change="toggleAll"
                            >
                        </th>
                        <th>Vigencia</th>
                        <th>Tipo de tasa</th>
                        <th class="text-end">Avalúo / Valor</th>
                        <th class="text-end">Interés mora</th>
                        <th class="text-end">Desc. interés</th>
                        <th class="text-end">Desc. incentivo</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="assessment in assessments.data" :key="assessment.id">
                        <tr>
                            <td>
                                <input
                                    type="checkbox"
                                    class="form-check-input"
                                    :checked="selectedYears.includes(assessment.fiscal_year)"
                                    @change="toggleYear(assessment.fiscal_year)"
                                >
                            </td>
                            <td>
                                <div class="fw-semibold">{{ assessment.fiscal_year }}</div>
                                <div class="text-muted-priv">
                                    {{ assessment.details?.length ?? 0 }} tasa{{ (assessment.details?.length ?? 0) !== 1 ? 's' : '' }}
                                    <template v-if="assessment.days_of_delay">
                                        · {{ formatFloat(assessment.days_of_delay, false, 0, 0) }} días de mora
                                    </template>
                                </div>
                            </td>
                            <td class="text-muted-priv fst-italic">Resumen anual</td>
                            <td class="text-end">{{ formatCurrency(assessment.record?.appraisal_value) }}</td>
                            <td class="text-end">{{ formatCurrency(assessment.total_interest) }}</td>
                            <td class="text-end">{{ formatCurrency(assessment.total_interest_discount) }}</td>
                            <td class="text-end">{{ formatCurrency(assessment.total_incentive_discount) }}</td>
                            <td class="text-end total-cell">{{ formatCurrency(assessment.total) }}</td>
                        </tr>

                        <tr
                            v-for="detail in assessment.details"
                            :key="detail.id"
                            class="table-pub-row-detail"
                        >
                            <td></td>
                            <td class="ps-3">
                                <i class="bi bi-arrow-return-right opacity-50"></i>
                            </td>
                            <td>
                                <div class="fw-medium">{{ rateSettingTypeLabels[detail.type] ?? detail.type }}</div>
                                <div class="opacity-75">
                                    {{ formatRateValueWithDivisor(detail) }}
                                    <i
                                        class="bi bi-info-circle opacity-75"
                                        style="cursor: help;"
                                        @mouseenter="(e) => showRatePopover(e as MouseEvent, detail)"
                                        @mouseleave="hideInfo"
                                    ></i>
                                </div>
                            </td>
                            <td class="text-end">
                                <div v-if="detail.gross_value !== null">
                                    <span class="opacity-75">Bruto:</span> {{ formatCurrency(detail.gross_value) }}
                                </div>
                                <div v-if="detail.net_value !== null">
                                    <span class="opacity-75">Neto:</span> {{ formatCurrency(detail.net_value) }}
                                    <i
                                        v-if="detail.applied_caps?.length || detail.min_value_applied"
                                        class="bi bi-info-circle opacity-75"
                                        style="cursor: help;"
                                        @mouseenter="(e) => showCapPopover(e as MouseEvent, detail)"
                                        @mouseleave="hideInfo"
                                    ></i>
                                </div>
                            </td>
                            <td class="text-end">{{ formatCurrency(detail.interest) }}</td>
                            <td class="text-end">{{ formatCurrency(detail.interest_discount) }}</td>
                            <td class="text-end">{{ formatCurrency(detail.incentive_discount) }}</td>
                            <td class="text-end">{{ formatCurrency(detail.total) }}</td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <div class="pagination-priv mt-3">
        <LengthAwarePaginatorLinks :paginator="assessments"></LengthAwarePaginatorLinks>
    </div>

    <Teleport to="body">
        <div
            v-if="hoveredInfo"
            class="priv-cap-tooltip"
            :style="{ top: infoPopoverPos.y + 'px', left: infoPopoverPos.x + 'px' }"
        >
            <div class="fw-semibold mb-1">{{ hoveredInfo.title }}</div>
            <div v-for="(line, index) in hoveredInfo.lines" :key="index" class="mb-1 text-muted-priv">
                {{ line }}
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.assessment-liquidation-table :deep(table.table-pub) {
    font-size: 1.2rem;
}

.assessment-liquidation-table :deep(table.table-pub thead th) {
    font-size: 0.95rem;
}

.assessment-liquidation-table :deep(table.table-pub tbody tr.table-pub-row-detail td) {
    font-size: 1em;
}

.assessment-liquidation-table :deep(.text-muted-priv) {
    font-size: 0.95em;
}
</style>
