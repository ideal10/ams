<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiInput, UiModal, UiTable, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { usePermissions } from '@/office/composables/usePermissions';
import { shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/mipg';
import { show, store } from '@/routes/office/mipg/internal_audit/plans';
import type { AuditPlanSummary } from '@/office/types/internalAudit';

/** The audit plan of each year. */
const props = defineProps<{ plans: AuditPlanSummary[]; year: number }>();

const { can } = usePermissions();
const { busy, send } = useArchiveRequest();
const canDirect = can('mipg.internal_audit.direct');
const isOpen = ref(false);
/** This year, or the one after the last plan. */
const newYear = ref(props.plans.length ? Math.max(props.year, props.plans[0].year + 1) : props.year);

const COLUMNS: UiColumn[] = [
    { key: 'year', label: 'Vigencia', align: 'center', width: '6rem' },
    { key: 'approved_on', label: 'Aprobación', format: (_value, row) => (row.approved_on ? `Acta ${row.approval_record} · ${shortDate(row.approved_on)}` : 'Pendiente') },
    { key: 'activities_count', label: 'Actividades', align: 'center' },
    { key: 'pending_changes', label: 'Cambios por aprobar', align: 'center', format: (value) => (value || '') },
    { key: 'status', label: 'Estado', align: 'center' },
];

const open = (year: number) => router.visit(show(year).url);

async function create() {
    const answer = await send(store(), { year: newYear.value });
    if (answer) {
        open(Number(answer.id));
    }
}
</script>

<template>
    <DocumentManagement title="Plan anual de auditoría" :enable-create="canDirect" :back-href="moduleIndex().url" @create="isOpen = true">
        <UiAlert tone="info" message="El Comité de Coordinación de Control Interno lo aprueba a más tardar el 31 de enero. Abra un plan con doble clic."></UiAlert>
        <UiTable :columns="COLUMNS" :rows="plans" openable empty="Todavía no hay planes." @open="open($event.year)">
            <template #cell-status="{ row }"><UiBadge :tone="row.status === 'approved' ? 'success' : 'warning'" :label="row.status_label"></UiBadge></template>
        </UiTable>

        <template #dialogs>
            <UiModal v-if="isOpen" :model-value="true" title="Nuevo plan" @update:model-value="isOpen = false">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info" message="Empieza con los criterios y la capacidad del último plan."></UiAlert>
                    <UiInput v-model.number="newYear" type="number" label="Vigencia" required min="2000" max="2100"></UiInput>
                </div>
                <template #footer><UiButton variant="primary" icon="add" label="Crear" :disabled="busy" @click="create"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
