<script setup lang="ts">
import { ref } from 'vue';
import { formatCurrency, formatFloat } from '@/private/formatting';
import { buildCapAndMinValueLines, buildRateExplanationLines, buildRateValueLabel, rateSettingTypeLabels } from '@/private/formatting/propertyTaxModifiers';
import type { PropertyTaxModifierLookups } from '@/private/formatting/propertyTaxModifiers';
import type { PropertyTaxAssessmentDetail } from '@/private/types/treasury/PropertyTaxAssessmentDetail';

const { detail, lookups } = defineProps<{
    detail: PropertyTaxAssessmentDetail;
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
        <td>
            <div class="fw-medium">{{ rateSettingTypeLabels[detail.type] ?? detail.type }}</div>
            <div class="opacity-75">
                {{ formatRateValueWithDivisor() }}
                <i
                    class="bi bi-info-circle opacity-75"
                    style="cursor: help;"
                    @mouseenter="(e) => showRatePopover(e as MouseEvent)"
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
                    @mouseenter="(e) => showCapPopover(e as MouseEvent)"
                    @mouseleave="hideInfo"
                ></i>
            </div>
        </td>
        <td class="text-end">{{ formatCurrency(detail.interest) }}</td>
        <td class="text-end">{{ formatCurrency(detail.interest_discount) }}</td>
        <td class="text-end">{{ formatCurrency(detail.incentive_discount) }}</td>
        <td class="text-end fw-bold">{{ formatCurrency(detail.total) }}</td>
    </tr>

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
