<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiDateInput, UiDetails, UiFormGrid, UiFormStatus, UiInput, UiModal, UiPanel, UiPanels, UiSelect, UiTable, UiTabs, UiTextarea, type UiColumn, type UiTone } from '@ideal10/stylebook';
import { downloadFile, openUrl } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaRecordHeader from '@/office/components/internal-audit/IaRecordHeader.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { shortDate } from '@/office/formatting/archive';
import { recordOptions } from '@/office/formatting/internalAudit';
import * as plans from '@/routes/office/mipg/internal_audit/plans';
import type { AuditPlanDetail, Criterion, PlanActivity, UnitRating } from '@/office/types/internalAudit';

/** The plan of a year: what is most critical, the days there are and what will be done. */
const props = defineProps<{ plan: AuditPlanDetail; kinds: Record<string, string>; deductionLabels: Record<string, string>; today: string }>();

type Tab = 'activities' | 'priorities' | 'capacity' | 'about';

const TABS: Record<Tab, string> = { activities: 'Actividades', priorities: 'Prioridad', capacity: 'Capacidad', about: 'Objetivo y alcance' };
const STATES: Record<PlanActivity['state'], UiTone> = { planned: 'neutral', running: 'warning', overdue: 'danger', done: 'success', cancelled: 'danger' };
const LEVELS: Record<string, UiTone> = { extreme: 'danger', high: 'danger', medium: 'warning', low: 'success', very_low: 'success' };
const SCORE_OPTIONS = [{ value: '', label: '' }, ...[1, 2, 3, 4, 5].map((score) => ({ value: score, label: String(score) }))];

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canDirect = can('mipg.internal_audit.direct');
const year = props.plan.year;
const isDraft = computed(() => props.plan.status === 'draft');
const isEditable = computed(() => canDirect && isDraft.value);

const tab = ref<Tab>('activities');
const tabs = computed(() => Object.entries(TABS).map(([key, label]) => ({ key, label, ...(key === 'activities' ? { count: props.plan.activities.length } : {}) })));
const currentTab = computed({ get: () => tab.value, set: (next: string) => void change(next as Tab) });

// What each tab edits, taken again from the plan after each save.

const draft = () => ({
    criteria: props.plan.criteria.map((criterion) => ({ ...criterion })),
    scores: Object.fromEntries(props.plan.ratings.map(({ unit_id: unit, scores }) => [unit, { ...scores }])) as Record<string, Record<string, number | ''>>,
    capacity: { auditors: props.plan.auditors, business_days: props.plan.business_days, deductions: { ...props.plan.deductions }, deficit_note: props.plan.deficit_note },
    about: { objective: props.plan.objective, scope: props.plan.scope },
});
const form = ref(draft());
const { hasChanges, markSaved } = useUnsavedChanges(() => form.value, () => isEditable.value);
watch(() => props.plan, () => {
    form.value = draft();
    markSaved();
});

const weights = computed(() => form.value.criteria.reduce((total, { weight }) => total + (Number(weight) || 0), 0));

/** The weighted rating while it is typed; null until every criterion has one. */
function rating(unit: UnitRating): string | null {
    const scores = form.value.scores[unit.unit_id] ?? {};

    return form.value.criteria.every(({ key }) => scores[key]) ? (form.value.criteria.reduce((total, { key, weight }) => total + Number(scores[key]) * Number(weight), 0) / 100).toFixed(2) : null;
}

function addCriterion() {
    const last = Math.max(0, ...form.value.criteria.map(({ key }) => Number(key.replace(/\D/g, '')) || 0));
    form.value.criteria.push({ key: `c${last + 1}`, name: '', weight: 0 });
}

const removeCriterion = (criterion: Criterion) => (form.value.criteria = form.value.criteria.filter((other) => other !== criterion));

const days = computed(() => {
    const { auditors, business_days: business, deductions } = form.value.capacity;
    const each = Object.values(deductions).reduce((total, value) => total + (Number(value) || 0), 0);
    const available = ((Number(business) || 0) - each) * (Number(auditors) || 0);

    return { each, available, balance: available - props.plan.capacity.needed };
});

async function finish(answer: Written | null, isWindow = false) {
    if (answer) {
        await messages.success(answer.message);
        if (isWindow) {
            activityWindow.value = false;
            step.value = null;
        }
        markSaved();
        router.reload();
    }
}

/** Saves the open tab; the toolbar has one Guardar for the three. */
async function save() {
    if (tab.value === 'priorities') {
        if (weights.value !== 100) {
            messages.alert(`Los pesos suman ${weights.value} % y deben sumar 100 %.`);
            return;
        }
        finish(await send(plans.prioritize(year), { criteria: form.value.criteria, scores: Object.fromEntries(Object.entries(form.value.scores).map(([unit, scores]) => [unit, Object.fromEntries(Object.entries(scores).map(([key, value]) => [key, value || null]))])) }));
    } else if (tab.value === 'capacity') {
        finish(await send(plans.capacity(year), form.value.capacity));
    } else if (tab.value === 'about') {
        finish(await send(plans.describe(year), form.value.about));
    }
}

async function change(next: Tab) {
    if (next === tab.value) {
        return;
    }
    if (hasChanges.value && !(await messages.confirm('Hay cambios sin guardar. ¿Descartarlos?'))) {
        return;
    }
    form.value = draft();
    tab.value = next;
}

// The window of an activity.

const activityWindow = ref(false);
/** null while creating. */
const current = ref<PlanActivity | null>(null);
const activity = reactive({ kind: 'audit', unit: '' as number | '', name: '', responsible: '', starts_on: '', ends_on: '', auditor_days: 0, reason: '' });

/** What is saved in a window loads the plan again, so what the tab has goes first. */
function isUnsaved(): boolean {
    if (hasChanges.value) {
        messages.alert('Guarde primero los cambios de esta pestaña.');
    }

    return hasChanges.value;
}

const headerItems = computed(() => [
    ...(props.plan.approved_on ? [{ label: 'Acta', value: `${props.plan.approval_record} · ${shortDate(props.plan.approved_on)}` }] : []),
    { label: 'Días disponibles', value: props.plan.capacity.available },
    { label: 'Días que pide', value: props.plan.capacity.needed },
]);

const ACTIVITY_COLUMNS = computed<UiColumn[]>(() => [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'name', label: 'Actividad' },
    { key: 'responsible', label: 'Responsable' },
    { key: 'starts_on', label: 'Fechas', align: 'center', nowrap: true },
    { key: 'auditor_days', label: 'Días', align: 'center', format: (value) => value || '' },
    { key: 'state', label: 'Estado', align: 'center' },
    ...(canDirect ? [{ key: 'actions', label: 'Acciones', align: 'center' as const, nowrap: true }] : []),
]);

/** The criteria are the columns of the priorities, so the page writes their cells by key. */
const priorityColumns = computed<UiColumn[]>(() => [
    { key: 'name', label: 'Unidad auditable' },
    ...form.value.criteria.map(({ key, name }) => ({ key, label: name, align: 'center' as const })),
    { key: 'total', label: 'Total', align: 'center' },
    { key: 'level', label: 'Criticidad', align: 'center' },
    { key: 'last_audited_on', label: 'Última auditoría', align: 'center', nowrap: true, format: (value) => shortDate(value) || 'Nunca' },
    { key: 'is_planned', label: 'En el plan', align: 'center' },
]);

const resultItems = computed(() => [
    { label: 'Días disponibles', value: days.value.available },
    { label: 'Días que piden las auditorías y los seguimientos', value: props.plan.capacity.needed },
    { label: days.value.balance < 0 ? 'Faltan' : 'Sobran', value: Math.abs(days.value.balance) },
]);

const kindOptions = computed(() => recordOptions(props.kinds));
const unitOptions = computed(() => props.plan.ratings.map(({ unit, name }) => ({ value: unit, label: name })));

const isOpen = (row: PlanActivity) => !['done', 'cancelled'].includes(row.state);

function openActivity(row: PlanActivity | null, unit: number | '' = '') {
    if (!canDirect || (row && !isOpen(row)) || isUnsaved()) {
        return;
    }
    current.value = row;
    Object.assign(activity, {
        kind: row?.kind ?? 'audit', unit: row?.unit ?? unit, name: row?.name ?? '', responsible: row?.responsible ?? '', starts_on: row?.starts_on ?? '', ends_on: row?.ends_on ?? '', auditor_days: row?.auditor_days ?? 0, reason: '',
    });
    activityWindow.value = true;
}

async function saveActivity() {
    const data = { ...activity, unit: activity.unit || null };
    finish(await send(current.value ? plans.update_activity({ plan: year, activity: current.value.id }) : plans.store_activity(year), data), true);
}

async function removeActivity(row: PlanActivity) {
    if (isDraft.value) {
        if (await messages.confirm(`¿Eliminar «${row.name}»?`)) {
            finish(await send(plans.remove_activity({ plan: year, activity: row.id })));
        }
        return;
    }
    const reason = await messages.ask(`¿Cancelar «${row.name}»?`, 'Motivo, para el Comité', { button: 'Cancelar actividad' });
    if (reason) {
        finish(await send(plans.remove_activity({ plan: year, activity: row.id }), { reason }));
    }
}

// The windows with a date and a text: the records of the committee and what was done.

type Step = 'approve' | 'approve_changes' | 'finish_activity';

const STEPS: Record<Step, { title: string; help: string; label: string; field: string; length: number }> = {
    approve: { title: 'Aprobar el plan', help: 'Con el acta del Comité. Después, la prioridad y la capacidad ya no se cambian.', label: 'Número del acta', field: 'record', length: 50 },
    approve_changes: { title: 'Aprobar los cambios', help: 'Con el acta del Comité que conoció los cambios del plan.', label: 'Número del acta', field: 'record', length: 50 },
    finish_activity: { title: 'Actividad cumplida', help: 'Diga qué se hizo y dónde está el soporte.', label: 'Resultado', field: 'result', length: 500 },
};
const step = ref<Step | null>(null);
const values = reactive({ date: '', text: '' });

function openStep(name: Step, row: PlanActivity | null = null) {
    if (isUnsaved()) {
        return;
    }
    current.value = row;
    Object.assign(values, { date: props.today, text: '' });
    step.value = name;
}

async function saveStep() {
    if (!step.value || !values.date || !values.text.trim()) {
        messages.alert('Complete todos los campos.');
        return;
    }
    const data = { date: values.date, [STEPS[step.value].field]: values.text };
    finish(await send(step.value === 'finish_activity' ? plans.finish_activity({ plan: year, activity: current.value!.id }) : plans[step.value](year), data), true);
}
</script>

<template>
    <DocumentManagement
        title="Plan anual de auditoría" :search-href="plans.index().url" :back-href="plans.index().url" :enable-submit="isEditable && tab !== 'activities'" enable-pdf-export enable-excel-export
        @submit="save" @pdf-export="openUrl(plans.pdf(year).url, '_blank')" @excel-export="downloadFile(plans.excel(year).url, messages.alert)"
    >
        <UiAlert v-for="warning in plan.warnings" :key="warning" tone="warning" :message="warning"></UiAlert>
        <IaRecordHeader :items="headerItems">
            <template #heading>
                <strong>{{ plan.year }}</strong>
                <UiBadge :tone="isDraft ? 'warning' : 'success'" :label="plan.status_label"></UiBadge>
                <UiBadge v-if="plan.pending_changes" tone="warning" :label="`${plan.pending_changes} por aprobar`"></UiBadge>
            </template>
            <template v-if="canDirect">
                <UiButton icon="add" label="Actividad" @click="openActivity(null)"></UiButton>
                <UiButton v-if="isDraft" variant="primary" icon="check" label="Aprobar" @click="openStep('approve')"></UiButton>
                <UiButton v-if="plan.pending_changes" variant="primary" icon="check" label="Aprobar cambios" @click="openStep('approve_changes')"></UiButton>
            </template>
        </IaRecordHeader>
        <div v-if="isEditable && tab !== 'activities'" class="flex justify-end"><UiFormStatus mode="editing" :dirty="hasChanges"></UiFormStatus></div>

        <UiTabs v-model="currentTab" :tabs="tabs">
            <template #panel-activities>
                <UiTable :columns="ACTIVITY_COLUMNS" :rows="plan.activities" :openable="canDirect" :row-disabled="(row) => !isOpen(row)" empty="El plan todavía no tiene actividades." @open="openActivity($event)">
                    <template #cell-name="{ row }">
                        {{ row.name }}<span class="ui-secondary">{{ row.kind_label }}<template v-if="row.unit_name && !row.name.includes(row.unit_name)"> · {{ row.unit_name }}</template></span>
                        <span v-if="row.change_reason" class="ui-secondary">Cambio: {{ row.change_reason }} ({{ row.is_change_pending ? 'pendiente del Comité' : `acta ${row.change_record}` }})</span>
                        <span v-if="row.result" class="ui-secondary">{{ shortDate(row.done_on) }}: {{ row.result }}</span>
                    </template>
                    <template #cell-starts_on="{ row }">{{ shortDate(row.starts_on) }}<span class="ui-secondary">{{ shortDate(row.ends_on) }}</span></template>
                    <template #cell-state="{ row }"><UiBadge :tone="STATES[row.state as PlanActivity['state']]" :label="row.state_label"></UiBadge></template>
                    <template #cell-actions="{ row }">
                        <span v-if="isOpen(row)" class="inline-flex gap-1" @dblclick.stop>
                            <UiButton v-if="!isDraft && row.kind !== 'audit'" size="sm" icon="check" icon-only title="Marcar como cumplida" label="Marcar como cumplida" @click="openStep('finish_activity', row)"></UiButton>
                            <UiButton variant="danger-outline" size="sm" :icon="isDraft ? 'trash' : 'ban'" icon-only :title="isDraft ? 'Eliminar' : 'Cancelar actividad'" :label="isDraft ? 'Eliminar' : 'Cancelar actividad'" :disabled="busy" @click="removeActivity(row)"></UiButton>
                        </span>
                    </template>
                </UiTable>
            </template>

            <template #panel-priorities>
                <UiTable :columns="priorityColumns" :rows="plan.ratings" row-key="unit_id" empty="El universo de auditoría está vacío.">
                    <template v-for="criterion in form.criteria" #[`head-${criterion.key}`]>
                        <template v-if="isEditable">
                            <UiInput v-model="criterion.name" maxlength="150" aria-label="Criterio"></UiInput>
                            <span class="inline-flex items-center gap-1 whitespace-nowrap">
                                <UiInput v-model.number="criterion.weight" class="w-16" inputmode="numeric" maxlength="3" aria-label="Peso"></UiInput> %
                                <UiButton v-if="form.criteria.length > 1" variant="danger-outline" size="sm" icon="minus" icon-only title="Quitar criterio" label="Quitar criterio" @click="removeCriterion(criterion)"></UiButton>
                            </span>
                        </template>
                        <template v-else>{{ criterion.name }}<span class="ui-secondary">{{ criterion.weight }} %</span></template>
                    </template>
                    <template #head-total>Total<span v-if="isEditable" class="ui-secondary">{{ weights }} %</span><UiButton v-if="isEditable" size="sm" icon="add" icon-only title="Agregar criterio" label="Agregar criterio" @click="addCriterion"></UiButton></template>
                    <template #cell-name="{ row }">{{ row.name }}<span v-if="row.legal_basis" class="ui-secondary">Obligatoria: {{ row.legal_basis }}</span></template>
                    <template v-for="criterion in form.criteria" #[`cell-${criterion.key}`]="{ row }">
                        <UiSelect v-if="isEditable && form.scores[row.unit_id]" v-model="form.scores[row.unit_id][criterion.key]" :options="SCORE_OPTIONS" :aria-label="`${criterion.name} de ${row.name}`"></UiSelect>
                        <template v-else>{{ row.scores[criterion.key] }}</template>
                    </template>
                    <template #cell-total="{ row }">{{ rating(row) ?? '' }}</template>
                    <template #cell-level="{ row }"><UiBadge v-if="row.level" :tone="LEVELS[row.level]" :label="row.level_label" :title="`Se audita cada ${row.years} año(s)`"></UiBadge></template>
                    <template #cell-is_planned="{ row }">
                        <template v-if="row.is_planned">Sí</template>
                        <UiButton v-else-if="canDirect" :variant="row.is_due ? 'primary' : 'outline'" size="sm" icon="add" icon-only :label="row.is_due ? 'Le toca este año: agregar la auditoría' : 'Agregar la auditoría'" :title="row.is_due ? 'Le toca este año: agregar la auditoría' : 'Agregar la auditoría'" @click="openActivity(null, row.unit)"></UiButton>
                        <template v-else>{{ row.is_due ? 'Le toca' : '' }}</template>
                    </template>
                </UiTable>
            </template>

            <template #panel-capacity>
                <UiPanels>
                    <UiPanel title="Días de cada auditor">
                        <template #actions><span class="text-muted">{{ days.each }} que no son para auditar</span></template>
                        <fieldset class="min-w-0" :disabled="!isEditable">
                            <UiFormGrid :columns="2">
                                <UiInput v-model.number="form.capacity.auditors" type="number" label="Auditores" required min="1"></UiInput>
                                <UiInput v-model.number="form.capacity.business_days" type="number" label="Días hábiles del año" required min="1" max="366"></UiInput>
                                <UiInput v-for="(name, key) in deductionLabels" :key="key" v-model.number="form.capacity.deductions[key]" type="number" :label="name" min="0" max="366"></UiInput>
                            </UiFormGrid>
                        </fieldset>
                    </UiPanel>
                    <UiPanel title="Resultado">
                        <div class="flex flex-col gap-gap">
                            <UiDetails :items="resultItems"></UiDetails>
                            <UiTextarea v-if="days.balance < 0 || form.capacity.deficit_note" v-model="form.capacity.deficit_note" label="Qué no se alcanza a cubrir" hint="para que lo conozca el Comité" :required="days.balance < 0" :rows="3" maxlength="1000" :disabled="!isEditable"></UiTextarea>
                        </div>
                    </UiPanel>
                </UiPanels>
            </template>

            <template #panel-about>
                <UiPanel>
                    <div class="flex flex-col gap-gap">
                        <UiTextarea v-model="form.about.objective" label="Objetivo" required :rows="4" maxlength="2000" :disabled="!isEditable"></UiTextarea>
                        <UiTextarea v-model="form.about.scope" label="Alcance" required :rows="4" maxlength="2000" :disabled="!isEditable"></UiTextarea>
                    </div>
                </UiPanel>
            </template>
        </UiTabs>

        <template #dialogs>
            <UiModal v-if="activityWindow" :model-value="true" size="lg" :title="current ? `Actividad ${current.number}` : 'Nueva actividad'" @update:model-value="activityWindow = false">
                <div class="flex flex-col gap-gap">
                    <UiAlert v-if="!isDraft" tone="warning" message="El plan ya se aprobó. El cambio queda pendiente del Comité; si es urgente, la actividad puede empezar."></UiAlert>
                    <UiFormGrid :columns="3">
                        <UiSelect v-model="activity.kind" label="Tipo" required :options="kindOptions"></UiSelect>
                        <UiSelect v-model="activity.unit" label="Unidad auditable" :required="activity.kind === 'audit'" :placeholder="activity.kind === 'audit' ? 'Escoja una' : 'Ninguna'" :options="unitOptions" class="ui-span-2"></UiSelect>
                        <UiInput v-model="activity.name" label="Nombre" :required="!activity.unit" maxlength="300" :placeholder="activity.unit ? 'Si lo deja vacío se arma con la unidad' : ''" class="ui-span-full"></UiInput>
                        <UiDateInput v-model="activity.starts_on" label="Inicio" required :min="`${year}-01-01`" :max="`${year}-12-31`"></UiDateInput>
                        <UiDateInput v-model="activity.ends_on" label="Fin" required :min="activity.starts_on || undefined"></UiDateInput>
                        <UiInput v-model.number="activity.auditor_days" type="number" label="Días de auditor" hint="auditores × días" required min="0"></UiInput>
                        <UiInput v-model="activity.responsible" label="Responsable" maxlength="200" class="ui-span-full"></UiInput>
                        <UiInput v-if="!isDraft" v-model="activity.reason" label="Motivo del cambio" required maxlength="500" class="ui-span-full"></UiInput>
                    </UiFormGrid>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="saveActivity"></UiButton></template>
            </UiModal>
            <UiModal v-if="step" :model-value="true" :title="STEPS[step].title" @update:model-value="step = null">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info" :message="STEPS[step].help"></UiAlert>
                    <UiDateInput v-model="values.date" label="Fecha" required :max="today"></UiDateInput>
                    <UiInput v-model="values.text" :label="STEPS[step].label" required :maxlength="STEPS[step].length"></UiInput>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="saveStep"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
