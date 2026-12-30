<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiDateInput, UiInput, UiModal, UiSelect, UiTable, UiTabs, type UiColumn } from '@ideal10/stylebook';
import { downloadFile } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaLegalKindDialog from '@/office/components/internal-audit/IaLegalKindDialog.vue';
import IaLegalReportDialog from '@/office/components/internal-audit/IaLegalReportDialog.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/mipg';
import { excel, index, plan, store, store_kind, update_kind } from '@/routes/office/mipg/internal_audit/legal_reports';
import { LEGAL_BADGES, type LegalReport, type LegalReportKind } from '@/office/types/internalAudit';

/** The reports the law asks of internal control in a year. */
const props = defineProps<{ year: number; reports: LegalReport[]; kinds: LegalReportKind[]; frequencies: Record<string, string>; today: string; maxUploads: number }>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canPlan = can('mipg.internal_audit.direct');
const canDeliver = canPlan || can('mipg.internal_audit.audit');

const tab = ref('calendar');
const tabs = computed(() => [{ key: 'calendar', label: 'Calendario', count: props.reports.length }, { key: 'catalogue', label: 'Catálogo', count: props.kinds.length }]);

const CALENDAR_COLUMNS: UiColumn[] = [
    { key: 'due_on', label: 'Fecha límite', nowrap: true, align: 'center', format: (value) => shortDate(value) || 'Por definir' },
    { key: 'name', label: 'Informe', secondary: 'legal_basis' },
    { key: 'period', label: 'Periodo' },
    { key: 'addressee', label: 'Destinatario' },
    { key: 'done_on', label: 'Presentado', nowrap: true, align: 'center', format: (value) => shortDate(value) },
    { key: 'state', label: 'Estado', align: 'center' },
];
const CATALOGUE_COLUMNS: UiColumn[] = [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'name', label: 'Informe', secondary: 'legal_basis' },
    { key: 'addressee', label: 'Destinatario' },
    { key: 'frequency_label', label: 'Frecuencia', nowrap: true, align: 'center' },
    { key: 'due_days', label: 'Fechas', align: 'center', format: (value) => (value as (number | null)[]).filter(Boolean).join(', ') },
    { key: 'notes', label: 'Observaciones' },
    { key: 'is_active', label: 'Estado', align: 'center' },
];
const thisYear = Number(props.today.slice(0, 4));
const years = computed(() => [...new Set([props.year, thisYear + 1, thisYear, thisYear - 1, thisYear - 2, thisYear - 3])].sort((a, b) => b - a));
const yearOptions = computed(() => years.value.map((value) => ({ value, label: String(value) })));
const kindOptions = computed(() => props.kinds.filter(({ is_active: isActive }) => isActive).map(({ number, name }) => ({ value: number, label: name })));
const go = (year: number) => router.get(index().url, { year }, { preserveState: true });
const overdue = computed(() => props.reports.filter(({ state }) => state === 'overdue').length);

type Window = 'report' | 'add' | 'kind';
const open = ref<Window | null>(null);
const report = ref<LegalReport | null>(null);
const kind = ref<LegalReportKind | null>(null);
const added = reactive({ kind: null as number | null, period: '', due_on: '' });

function openReport(row: LegalReport) {
    report.value = row;
    open.value = 'report';
}

function openKind(row: LegalReportKind | null) {
    if (canPlan) {
        kind.value = row;
        open.value = 'kind';
    }
}

function openAdd() {
    Object.assign(added, { kind: null, period: '', due_on: '' });
    open.value = 'add';
}

async function finish(answer: Written | null) {
    if (answer) {
        await messages.success(answer.message);
        open.value = null;
        router.reload();
    }
}

const createCalendar = async () => finish(await send(plan(), { year: props.year }));
const add = async () => finish(await send(store(), { ...added }));
const saveKind = async (data: Record<string, unknown>) => finish(await send(kind.value ? update_kind(kind.value.number) : store_kind(), data));
</script>

<template>
    <DocumentManagement title="Informes de ley" enable-excel-export :back-href="moduleIndex().url" @excel-export="downloadFile(excel({ query: { year } }).url, messages.alert)">
        <UiAlert v-if="overdue" tone="danger" :message="`Informes vencidos: ${overdue}.`"></UiAlert>
        <UiAlert v-else tone="info" message="Los informes que vencen en el año, con la prueba de que se presentaron. Abra uno con doble clic."></UiAlert>
        <div class="flex flex-wrap items-end gap-gap">
            <UiSelect :model-value="year" label="Año" class="w-32" :options="yearOptions" @update:model-value="go(Number($event))"></UiSelect>
            <template v-if="canPlan">
                <UiButton :variant="reports.length ? 'outline' : 'primary'" icon="add" :label="reports.length ? 'Completar calendario' : `Crear calendario de ${year}`" :disabled="busy" @click="createCalendar"></UiButton>
                <UiButton v-if="kinds.length" icon="add" label="Otro informe" @click="openAdd"></UiButton>
            </template>
        </div>
        <UiTabs v-model="tab" :tabs="tabs">
            <template #panel-calendar>
                <UiTable :columns="CALENDAR_COLUMNS" :rows="reports" openable empty="El año no tiene calendario." @open="openReport">
                    <template #cell-state="{ row }"><UiBadge :tone="LEGAL_BADGES[row.state as keyof typeof LEGAL_BADGES]" :label="row.state_label"></UiBadge></template>
                </UiTable>
            </template>
            <template #panel-catalogue>
                <div v-if="canPlan"><UiButton icon="add" label="Informe" @click="openKind(null)"></UiButton></div>
                <UiTable :columns="CATALOGUE_COLUMNS" :rows="kinds" row-key="number" :openable="canPlan" empty="El catálogo se crea con el primer calendario." @open="openKind">
                    <template #cell-is_active="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'danger'" :label="row.is_active ? 'Activo' : 'Inactivo'"></UiBadge></template>
                </UiTable>
            </template>
        </UiTabs>

        <template #dialogs>
            <IaLegalReportDialog v-if="open === 'report' && report" :key="report.id" :report="report" :can-deliver="canDeliver" :can-plan="canPlan" :today="today" :max-uploads="maxUploads" @written="finish" @close="open = null"></IaLegalReportDialog>
            <IaLegalKindDialog v-if="open === 'kind'" :kind="kind" :frequencies="frequencies" :busy="busy" @save="saveKind" @close="open = null"></IaLegalKindDialog>
            <UiModal v-if="open === 'add'" :model-value="true" title="Otro informe" @update:model-value="open = null">
                <div class="flex flex-col gap-gap">
                    <UiSelect :model-value="added.kind ?? ''" label="Informe" required placeholder="Escoja" :options="kindOptions" @update:model-value="added.kind = $event === '' ? null : Number($event)"></UiSelect>
                    <UiInput v-model="added.period" label="Periodo o asunto" required maxlength="100"></UiInput>
                    <UiDateInput v-model="added.due_on" label="Fecha límite" required></UiDateInput>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="add"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
