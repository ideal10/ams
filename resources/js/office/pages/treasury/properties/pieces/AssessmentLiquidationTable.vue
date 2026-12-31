<script setup lang="ts">
import { computed } from 'vue';
import { UiCheckbox, UiIcon, UiPanel, UiStat } from '@ideal10/stylebook';
import { useAmountsPreview } from '@/shared/composables/useAmountsPreview';
import { useHoverPopover } from '@/shared/composables/useHoverPopover';
import { formatCurrency, formatFloat } from '@/office/formatting';
import { buildCapAndMinValueLines, buildRateExplanationLines, buildRateValueLabel, rateSettingTypeLabels } from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { AmountsPreview, YearSummary } from '@/shared/types/AmountsPreview';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import type { PropertyTaxAssessmentDetail } from '@/office/types/treasury/PropertyTaxAssessmentDetail';

const { assessments, lookups, preview, yearRows } = defineProps<{
    assessments: PropertyTaxAssessment[];
    lookups: PropertyTaxModifierLookups;
    /** Amounts of the ticked years; makes the years selectable. */
    preview?: AmountsPreview;
    /** Amounts of a document already made. */
    yearRows?: Record<number, YearSummary>;
}>();

const { hoveredInfo, infoPopoverPos, showInfo, hideInfo } = useHoverPopover();

function showCapPopover(e: MouseEvent, detail: PropertyTaxAssessmentDetail) {
    showInfo(e, 'Topes aplicados', buildCapAndMinValueLines(detail));
}

function showRatePopover(e: MouseEvent, detail: PropertyTaxAssessmentDetail) {
    showInfo(e, 'Por qué esta tarifa', buildRateExplanationLines(detail, lookups));
}

function formatRateValueWithDivisor(detail: PropertyTaxAssessmentDetail): string {
    return buildRateValueLabel(detail.concept_rate, formatFloat);
}

/** Fiscal years ticked in the table; bind it to read or preset the selection. */
const selectedYears = defineModel<number[]>('selectedYears', { default: () => [] });

function toggleYear(year: number) {
    const idx = selectedYears.value.indexOf(year);
    selectedYears.value = idx === -1
        ? [...selectedYears.value, year]
        : selectedYears.value.filter(selected => selected !== year);
}

const allSelected = computed(() =>
    assessments.length > 0 && assessments.every(a => selectedYears.value.includes(a.fiscal_year)),
);

function toggleAll() {
    selectedYears.value = allSelected.value ? [] : assessments.map(a => a.fiscal_year);
}

const { isCurrent } = useAmountsPreview('preview', () => selectedYears.value, () => preview?.years);

const selectable = computed(() => preview !== undefined);

/** Whole pesos per fiscal year, as the document charges them. */
const rows = computed(() => preview?.rows ?? yearRows ?? {});

function formatSelectedTotal(value: number | undefined): string {
    return selectedYears.value.length === 0 || !isCurrent.value ? '—' : formatCurrency(value);
}
</script>

<template>
    <UiPanel v-if="selectable">
        <div class="grid grid-cols-2 gap-gap" :class="preview?.administrative_charge ? 'md:grid-cols-6' : 'md:grid-cols-5'">
            <UiStat label="Vigencias seleccionadas" :value="selectedYears.length || '—'"></UiStat>
            <UiStat label="Intereses" :value="formatSelectedTotal(preview?.total_interest)"></UiStat>
            <UiStat label="Desc. interés" :value="formatSelectedTotal(preview?.total_interest_discount)"></UiStat>
            <UiStat label="Desc. incentivo" :value="formatSelectedTotal(preview?.total_incentive_discount)"></UiStat>
            <UiStat v-if="preview?.administrative_charge" label="Cargo administrativo" :value="formatSelectedTotal(preview.administrative_charge)"></UiStat>
            <UiStat label="Total a pagar" :value="formatSelectedTotal(preview?.total)"></UiStat>
        </div>
    </UiPanel>

    <div class="ui-table-wrap">
        <table class="ui-table ui-table--raw">
            <thead class="ui-table__head">
                <tr>
                    <th v-if="selectable" class="w-9">
                        <UiCheckbox :model-value="allSelected" aria-label="Seleccionar todas" @update:model-value="toggleAll"></UiCheckbox>
                    </th>
                    <th>Vigencia</th>
                    <th>Tipo de tasa</th>
                    <th class="text-right">Avalúo / Valor</th>
                    <th class="text-right">Interés mora</th>
                    <th class="text-right">Desc. interés</th>
                    <th class="text-right">Desc. incentivo</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="assessment in assessments" :key="assessment.id">
                    <tr>
                        <td v-if="selectable" class="ui-table__td">
                            <UiCheckbox
                                :model-value="selectedYears.includes(assessment.fiscal_year)"
                                :aria-label="`Seleccionar vigencia ${assessment.fiscal_year}`"
                                @update:model-value="toggleYear(assessment.fiscal_year)"
                            ></UiCheckbox>
                        </td>
                        <td class="ui-table__td">
                            <div class="font-semibold">{{ assessment.fiscal_year }}</div>
                            <div class="text-muted">
                                {{ assessment.details?.length ?? 0 }} tasa{{ (assessment.details?.length ?? 0) !== 1 ? 's' : '' }}
                                <template v-if="assessment.days_of_delay">
                                    · {{ formatFloat(assessment.days_of_delay, false, 0, 0) }} días de mora
                                </template>
                            </div>
                        </td>
                        <td class="ui-table__td italic text-muted">Resumen anual</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(assessment.record?.appraisal_value) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(rows[assessment.fiscal_year]?.total_interest) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(rows[assessment.fiscal_year]?.total_interest_discount) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(rows[assessment.fiscal_year]?.total_incentive_discount) }}</td>
                        <td class="ui-table__td text-right font-bold">{{ formatCurrency(rows[assessment.fiscal_year]?.total) }}</td>
                    </tr>

                    <tr
                        v-for="detail in assessment.details"
                        :key="detail.id"
                        class="ui-table__row ui-table__row--detail"
                    >
                        <td v-if="selectable" class="ui-table__td"></td>
                        <td class="ui-table__td pl-3">
                            <UiIcon name="arrow-right" size="sm" class="opacity-50"></UiIcon>
                        </td>
                        <td class="ui-table__td">
                            <div class="font-medium">{{ rateSettingTypeLabels[detail.type] ?? detail.type }}</div>
                            <div>
                                {{ formatRateValueWithDivisor(detail) }}
                                <UiIcon
                                    name="info"
                                    size="sm"
                                    class="cursor-help"
                                    @mouseenter="(e: MouseEvent) => showRatePopover(e, detail)"
                                    @mouseleave="hideInfo"
                                ></UiIcon>
                            </div>
                        </td>
                        <td class="ui-table__td text-right">
                            <div v-if="detail.gross_value !== null">
                                <span class="text-muted">Bruto:</span> {{ formatCurrency(detail.gross_value) }}
                            </div>
                            <div v-if="detail.net_value !== null">
                                <span class="text-muted">Neto:</span> {{ formatCurrency(detail.net_value) }}
                                <UiIcon
                                    v-if="detail.applied_caps?.length || detail.min_value_applied"
                                    name="info"
                                    size="sm"
                                    class="cursor-help"
                                    @mouseenter="(e: MouseEvent) => showCapPopover(e, detail)"
                                    @mouseleave="hideInfo"
                                ></UiIcon>
                            </div>
                        </td>
                        <td class="ui-table__td text-right">{{ formatCurrency(detail.interest) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(detail.interest_discount) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(detail.incentive_discount) }}</td>
                        <td class="ui-table__td text-right">{{ formatCurrency(detail.total) }}</td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <Teleport to="body">
        <div
            v-if="hoveredInfo"
            class="pointer-events-none fixed z-50 max-w-sm rounded-control border border-line bg-surface p-2 text-note shadow-card"
            :style="{ top: infoPopoverPos.y + 'px', left: infoPopoverPos.x + 'px' }"
        >
            <div class="mb-1 font-semibold">{{ hoveredInfo.title }}</div>
            <div v-for="(line, index) in hoveredInfo.lines" :key="index" class="mb-1 text-muted">
                {{ line }}
            </div>
        </div>
    </Teleport>
</template>
