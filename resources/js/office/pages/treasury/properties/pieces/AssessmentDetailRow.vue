<script setup lang="ts">
import { UiIcon } from '@ideal10/stylebook';
import { useHoverPopover } from '@/shared/composables/useHoverPopover';
import { formatCurrency, formatFloat } from '@/office/formatting';
import { buildCapAndMinValueLines, buildRateExplanationLines, buildRateValueLabel, rateSettingTypeLabels } from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxModifierLookups } from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxAssessmentDetail } from '@/office/types/treasury/PropertyTaxAssessmentDetail';

const { detail, lookups } = defineProps<{
    detail: PropertyTaxAssessmentDetail;
    lookups: PropertyTaxModifierLookups;
}>();

const { hoveredInfo, infoPopoverPos, showInfo, hideInfo } = useHoverPopover();

function showCapPopover(e: MouseEvent) {
    showInfo(e, 'Topes aplicados', buildCapAndMinValueLines(detail));
}

function showRatePopover(e: MouseEvent) {
    showInfo(e, 'Por qué esta tarifa', buildRateExplanationLines(detail, lookups));
}

function formatRateValueWithDivisor(): string {
    return buildRateValueLabel(detail.concept_rate, formatFloat);
}
</script>

<template>
    <tr>
        <td class="ui-table__td">
            <div class="font-medium">{{ rateSettingTypeLabels[detail.type] ?? detail.type }}</div>
            <div class="text-muted">
                {{ formatRateValueWithDivisor() }}
                <UiIcon
                    name="info"
                    size="sm"
                    class="cursor-help"
                    @mouseenter="(e: MouseEvent) => showRatePopover(e)"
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
                    @mouseenter="(e: MouseEvent) => showCapPopover(e)"
                    @mouseleave="hideInfo"
                ></UiIcon>
            </div>
        </td>
        <td class="ui-table__td text-right">{{ formatCurrency(detail.interest) }}</td>
        <td class="ui-table__td text-right">{{ formatCurrency(detail.interest_discount) }}</td>
        <td class="ui-table__td text-right">{{ formatCurrency(detail.incentive_discount) }}</td>
        <td class="ui-table__td text-right font-bold">{{ formatCurrency(detail.total) }}</td>
    </tr>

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
