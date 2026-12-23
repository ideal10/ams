<script setup lang="ts">
import { UiBadge, UiTable, type UiColumn } from '@ideal10/stylebook';
import { router } from '@inertiajs/vue3';
import { PLAN_BADGES, type ImprovementPlanRow } from '@/office/types/internalAudit';

/** A list of improvement plans. */
const props = defineProps<{ plans: ImprovementPlanRow[]; urlFor: (number: string) => string }>();

const columns: UiColumn[] = [
    { key: 'number', label: 'Plan', align: 'center', nowrap: true, width: '7rem' },
    { key: 'unit_name', label: 'Unidad', secondary: 'responsible_name' },
    { key: 'source_label', label: 'Fuente', secondary: 'source_reference' },
    { key: 'actions_count', label: 'Acciones', align: 'center' },
    { key: 'verified_count', label: 'Verificadas', align: 'center' },
    { key: 'overdue_count', label: 'Vencidas', align: 'center' },
    { key: 'status_label', label: 'Estado', align: 'center' },
];

const open = (plan: ImprovementPlanRow) => router.visit(props.urlFor(plan.number));
</script>

<template>
    <UiTable :columns="columns" :rows="plans" openable open-text="Doble clic para abrirlo" empty="No hay planes de mejoramiento." @open="(row) => open(row as ImprovementPlanRow)">
        <template #cell-overdue_count="{ row }"><UiBadge v-if="row.overdue_count" tone="danger" :label="row.overdue_count"></UiBadge></template>
        <template #cell-status_label="{ row }"><UiBadge :tone="PLAN_BADGES[(row as ImprovementPlanRow).status]" :label="row.status_label"></UiBadge></template>
    </UiTable>
</template>
