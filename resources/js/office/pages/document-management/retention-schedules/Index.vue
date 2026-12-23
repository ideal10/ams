<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiTable, type UiColumn, type UiTone } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/document_management';
import { create, show } from '@/routes/office/document_management/retention_schedules';
import type { RetentionSchedule, ScheduleStatus } from '@/office/types/documentManagement';

/** Every version of the retention table, the newest first. */
defineProps<{ schedules: RetentionSchedule[] }>();

const TONES: Record<ScheduleStatus, UiTone> = { draft: 'warning', current: 'success', historical: 'neutral' };

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Versión', align: 'center' },
    { key: 'name', label: 'Nombre' },
    { key: 'approval_act', label: 'Acto de aprobación' },
    { key: 'validation_act', label: 'Convalidación' },
    { key: 'registry_number', label: 'Registro RUSD' },
    { key: 'series_count', label: 'Series', align: 'center' },
    { key: 'effective_from', label: 'Rige desde', format: 'date', align: 'center' },
    { key: 'effective_until', label: 'Hasta', format: 'date', align: 'center' },
    { key: 'status_label', label: 'Estado', align: 'center' },
];

const open = (schedule: RetentionSchedule) => router.visit(show(schedule.number).url);
</script>

<template>
    <DocumentManagement title="Tabla de Retención Documental" :create-href="create().url" create-route="office.document_management.retention_schedules.create" :back-href="moduleIndex().url">
        <h2 class="text-note font-semibold text-copy">Versiones: {{ schedules.length }}</h2>
        <UiAlert tone="info">Abra una versión con doble clic. Los expedientes usan la versión vigente.</UiAlert>
        <UiTable fill openable :columns="COLUMNS" :rows="schedules" empty="Todavía no hay versiones. Cree la primera con Nuevo." @open="open">
            <template #cell-approval_act="{ row }">{{ row.approval_act }}<span class="ui-secondary">{{ shortDate(row.approval_date) }}</span></template>
            <template #cell-validation_act="{ row }">{{ row.validation_act }}<span class="ui-secondary">{{ shortDate(row.validation_date) }}</span></template>
            <template #cell-registry_number="{ row }">{{ row.registry_number }}<span class="ui-secondary">{{ shortDate(row.registry_date) }}</span></template>
            <template #cell-status_label="{ row }"><UiBadge :tone="TONES[row.status as ScheduleStatus]" :label="row.status_label"></UiBadge></template>
        </UiTable>
    </DocumentManagement>
</template>
