<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiDateInput, UiFormGrid, UiFormStatus, UiInput, UiModal, UiPanel, UiPanels, UiTable, UiTabs, UiTextarea, UiDetails, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaDocuments from '@/office/components/internal-audit/IaDocuments.vue';
import IaFilePicker from '@/office/components/internal-audit/IaFilePicker.vue';
import IaFindings from '@/office/components/internal-audit/IaFindings.vue';
import IaPaperDialog from '@/office/components/internal-audit/IaPaperDialog.vue';
import IaPersonField from '@/office/components/internal-audit/IaPersonField.vue';
import IaRecordHeader from '@/office/components/internal-audit/IaRecordHeader.vue';
import IaRecordStepper from '@/office/components/internal-audit/IaRecordStepper.vue';
import IaReport from '@/office/components/internal-audit/IaReport.vue';
import IaRequests from '@/office/components/internal-audit/IaRequests.vue';
import IaRiskDialog from '@/office/components/internal-audit/IaRiskDialog.vue';
import IaTeamPicker from '@/office/components/internal-audit/IaTeamPicker.vue';
import IaTestDialog from '@/office/components/internal-audit/IaTestDialog.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { shortDate } from '@/office/formatting/archive';
import * as audits from '@/routes/office/mipg/internal_audit/audits';
import { show as showPlan } from '@/routes/office/mipg/internal_audit/improvement_plans';
import type { Neighbors } from '@/office/types/documentManagement';
import { AUDIT_BADGES, RESULT_BADGES, type AuditDetail, type AuditDocument, type AuditOptions, type Auditor, type AuditRisk, type AuditTest } from '@/office/types/internalAudit';

/** An audit and what its step allows. */
const props = defineProps<{ audit: AuditDetail; neighbors: Neighbors; canWork: boolean; ownId: string; auditors: Auditor[]; options: AuditOptions }>();

type Tab = 'planning' | 'risks' | 'programme' | 'requests' | 'findings' | 'report' | 'documents';

const TABS: Record<Tab, string> = { planning: 'Planeación', risks: 'Riesgos y controles', programme: 'Programa y papeles', requests: 'Solicitudes', findings: 'Hallazgos', report: 'Informe', documents: 'Documentos' };

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const number = props.audit.number;
const status = computed(() => props.audit.status);
const directs = can('mipg.internal_audit.direct');
const isPlanning = computed(() => status.value === 'planning');
const isActive = computed(() => ['planning', 'execution', 'communication'].includes(status.value));
const canPlan = computed(() => props.canWork && isPlanning.value);
const canRate = computed(() => props.canWork && ['planning', 'execution'].includes(status.value));
/** Once approved, the programme changes with the head of internal control. */
const canProgramme = computed(() => canPlan.value || (directs && status.value === 'execution'));
/** A test is changed while planning; in the execution its row opens the working paper. */
const opensPapers = computed(() => !isPlanning.value);
const counts = computed<Partial<Record<Tab, number>>>(() => ({ risks: props.audit.risks.length, programme: props.audit.tests.length, requests: props.audit.requests.length, findings: props.audit.findings.length, documents: props.audit.documents.length }));
const ownDeclaration = computed(() => props.audit.members.find(({ id }) => id === props.ownId));

const tabs = computed(() => Object.entries(TABS).map(([key, label]) => ({ key, label, ...(key in counts.value ? { count: counts.value[key as Tab] } : {}) })));

const tab = ref<Tab>(isPlanning.value ? 'planning' : status.value === 'execution' ? 'programme' : status.value === 'communication' ? 'findings' : 'report');

const draft = () => ({
    title: props.audit.title, auditee: props.audit.auditee_identification, delegate: props.audit.delegate_identification, objective: props.audit.objective ?? '', scope: props.audit.scope ?? '',
    criteria: props.audit.criteria ?? '', understanding: props.audit.understanding ?? '', period_from: props.audit.period_from ?? '', period_until: props.audit.period_until ?? '',
    starts_on: props.audit.starts_on, ends_on: props.audit.ends_on, opening_on: props.audit.opening_on ?? '', control_threshold: props.audit.control_threshold,
});
const form = ref(draft());
const names = ref({ auditee: props.audit.auditee_name, delegate: props.audit.delegate_name });
const { hasChanges, markSaved } = useUnsavedChanges(() => form.value, () => canPlan.value);
watch(() => props.audit, () => {
    form.value = draft();
    names.value = { auditee: props.audit.auditee_name, delegate: props.audit.delegate_name };
    markSaved();
});

const headerItems = computed(() => [
    { label: 'Unidad', value: props.audit.unit_name },
    { label: 'Responsable', value: props.audit.auditee_name || 'Sin definir' },
    { label: 'Fechas', value: `${shortDate(props.audit.starts_on)} a ${shortDate(props.audit.ends_on)}` },
    ...(props.audit.programme_approved_at ? [{ label: 'Programa aprobado', value: `${props.audit.programme_approved_at} · ${props.audit.programme_approved_by}` }] : []),
]);

const memberItems = computed(() => props.audit.members.map((member) => ({
    label: `${member.name}${member.is_lead ? ' · líder' : ''}`,
    value: member.declared_at ? (member.conflict ? `Declaró un conflicto: ${member.conflict}` : `Sin conflictos de interés · ${member.declared_at}`) : 'No ha declarado sus conflictos de interés',
    wide: true,
})));

const letterItems = computed(() => [
    { label: 'Compromiso, de Control Interno', value: props.audit.commitment_signed_at ? `${props.audit.commitment_signed_by} · ${props.audit.commitment_signed_at}` : 'Sin firmar', wide: true },
    { label: 'Representación, del auditado', value: props.audit.representation_signed_at ? `${props.audit.representation_signed_by} · ${props.audit.representation_signed_at}` : 'Sin firmar', wide: true },
]);

const RISK_COLUMNS = computed<UiColumn[]>(() => [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'description', label: 'Riesgo' },
    { key: 'probability', label: 'Probabilidad', align: 'center' },
    { key: 'impact', label: 'Impacto', align: 'center' },
    { key: 'control', label: 'Control', format: (value) => value || 'Sin control' },
    { key: 'design_rating', label: 'Diseño', align: 'center' },
    { key: 'is_testable', label: 'Se prueba con', align: 'center', nowrap: true, format: (value) => (value ? props.options.testKinds.operation : props.options.testKinds.substantive) },
]);

const TEST_COLUMNS = computed<UiColumn[]>(() => [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'name', label: 'Prueba', secondary: 'kind_label' },
    { key: 'risk_number', label: 'Riesgo', align: 'center' },
    { key: 'criterion', label: 'Criterio' },
    { key: 'sample', label: 'Muestra' },
    { key: 'assignee', label: 'Auditor' },
    { key: 'due_on', label: 'Fecha límite', align: 'center', nowrap: true, format: (value) => shortDate(value) },
    { key: 'result', label: 'Resultado', align: 'center' },
    ...(canProgramme.value ? [{ key: 'actions', label: 'Acciones', align: 'center' as const, nowrap: true }] : []),
]);

const report = ref<InstanceType<typeof IaReport> | null>(null);

type Window = 'team' | 'risk' | 'test' | 'paper' | 'conflict' | 'limitation';
const open = ref<Window | null>(null);
const risk = ref<AuditRisk | null>(null);
const test = ref<AuditTest | null>(null);
const team = ref<string[]>([]);
const text = ref('');
const files = ref<File[]>([]);

/** What is missing before the programme can be approved. */
const missing = computed(() => {
    const { audit } = props;

    return isPlanning.value ? [
        !audit.auditee_identification || !audit.objective || !audit.scope || !audit.criteria ? 'responsable, objetivo, alcance y criterios' : '',
        audit.commitment_signed_at ? '' : 'carta de compromiso',
        audit.representation_signed_at || audit.scope_limitation ? '' : 'carta de representación del auditado',
        audit.members.some(({ declared_at: declared }) => !declared) ? 'declaración de conflictos de interés del equipo' : '',
        audit.tests.length ? '' : 'pruebas en el programa',
    ].filter(Boolean) : [];
});
/** Those who may be chosen now, and those who already are. */
const candidates = computed(() => [...props.auditors, ...props.audit.members.filter(({ id }) => !props.auditors.some((auditor) => auditor.id === id))]);

/** The other writes load the audit again, so the planning goes first. */
function isUnsaved(): boolean {
    if (hasChanges.value) {
        messages.alert('Guarde primero los cambios de la planeación.');
    } else if (report.value?.hasChanges) {
        messages.alert('Guarde primero los cambios del informe.');
    }

    return hasChanges.value || !!report.value?.hasChanges;
}

async function finish(answer: Written | null) {
    if (answer) {
        await messages.success(answer.message);
        open.value = null;
        markSaved();
        router.reload();
    }
}

const save = async () => finish(await send(audits.plan(number), form.value));

function openWindow(name: Window, value: AuditRisk | AuditTest | null = null) {
    if (isUnsaved()) {
        return;
    }
    risk.value = name === 'risk' ? (value as AuditRisk | null) : null;
    test.value = name === 'test' || name === 'paper' ? (value as AuditTest | null) : null;
    team.value = props.audit.members.map(({ id }) => id);
    text.value = name === 'conflict' ? (ownDeclaration.value?.conflict ?? '') : (props.audit.scope_limitation ?? '');
    open.value = name;
}

const saveTeam = async () => finish(await send(audits.team(number), { team: team.value }));
const saveText = async () => finish(await (open.value === 'conflict' ? send(audits.declare(number), { conflict: text.value }) : send(audits.limit_scope(number), { limitation: text.value })));
const saveRisk = async (data: Record<string, unknown>) => finish(await send(risk.value ? audits.update_risk({ audit: number, risk: risk.value.id }) : audits.store_risk(number), data));
const saveTest = async (data: Record<string, unknown>) => finish(await send(test.value ? audits.update_test({ audit: number, test: test.value.id }) : audits.store_test(number), data));

async function remove(name: 'risk' | 'test', row: AuditRisk | AuditTest) {
    if (!isUnsaved() && await messages.confirm(name === 'risk' ? `¿Eliminar el riesgo ${row.number}?` : `¿Eliminar la prueba ${row.number}?`)) {
        finish(await send(name === 'risk' ? audits.delete_risk({ audit: number, risk: row.id }) : audits.delete_test({ audit: number, test: row.id })));
    }
}

const openTest = (row: AuditTest) => (opensPapers.value ? openWindow('paper', row) : canProgramme.value && openWindow('test', row));
const reviewState = (row: AuditTest) => (row.reviewed_at ? 'Revisado' : row.finished_at ? 'Por revisar' : row.review_note ? 'Devuelto' : '');

const attach = async () => {
    const answer = await send(audits.attach(number), { files: files.value });
    files.value = answer ? [] : files.value;
    finish(answer);
};

async function removeDocument(document: AuditDocument) {
    if (!isUnsaved() && await messages.confirm(`¿Eliminar «${document.name}»?`)) {
        finish(await send(audits.delete_document({ audit: number, document: document.id })));
    }
}

async function signCommitment() {
    if (!isUnsaved() && await messages.confirm('¿Firmar la carta de compromiso?', 'El responsable de la unidad verá la auditoría y podrá firmar la suya. Si después cambian el objetivo, el alcance, los criterios o las fechas, se firman otra vez.')) {
        finish(await send(audits.sign_commitment(number)));
    }
}

async function approve() {
    if (!isUnsaved() && await messages.confirm('¿Aprobar el programa?', 'Empieza la ejecución y la planeación ya no se cambia.')) {
        finish(await send(audits.approve_programme(number)));
    }
}

async function annul() {
    if (isUnsaved()) {
        return;
    }
    const reason = await messages.ask(`¿Anular la auditoría ${number}?`, 'Motivo', { button: 'Anular', maxlength: 500 });
    if (reason) {
        finish(await send(audits.annul(number), { reason }));
    }
}
</script>

<template>
    <DocumentManagement title="Auditoría interna" :search-href="audits.index().url" :back-href="audits.index().url" :enable-submit="canPlan && tab === 'planning'" @submit="save">
        <UiAlert v-if="audit.annulment_reason" tone="danger" :message="`Anulada: ${audit.annulment_reason}`"></UiAlert>
        <UiAlert v-else-if="missing.length" tone="info" :message="`Para aprobar el programa falta: ${missing.join('; ')}.`"></UiAlert>
        <UiAlert v-if="audit.scope_limitation" tone="warning" :message="`Limitación al alcance: ${audit.scope_limitation} Infórmela al representante legal y al Comité.`"></UiAlert>
        <IaRecordHeader :items="headerItems">
            <template #heading>
                <IaRecordStepper :key="number" :current="number" :neighbors="neighbors" :url-for="(key) => audits.show(String(key)).url" previous-title="Auditoría anterior" next-title="Auditoría siguiente" label="Número"></IaRecordStepper>
                <UiBadge :tone="AUDIT_BADGES[status as keyof typeof AUDIT_BADGES]" :label="audit.status_label"></UiBadge>
                <span class="text-muted">{{ audit.title }}</span>
            </template>
            <UiButton v-if="directs && isActive && !audit.improvement_plan" variant="danger-outline" icon="ban" label="Anular" :disabled="busy" @click="annul"></UiButton>
            <UiButton as="a" icon="print" label="Anuncio" target="_blank" :href="audits.letter({ audit: number, letter: 'notice' }).url"></UiButton>
            <UiButton as="a" icon="print" label="Compromiso" target="_blank" :href="audits.letter({ audit: number, letter: 'commitment' }).url"></UiButton>
            <UiButton as="a" icon="print" label="Representación" target="_blank" :href="audits.letter({ audit: number, letter: 'representation' }).url"></UiButton>
            <UiButton v-if="audit.improvement_plan" icon="list" :label="`Plan ${audit.improvement_plan}`" :title="audit.improvement_plan_status ?? ''" :href="showPlan(audit.improvement_plan).url"></UiButton>
            <UiButton v-if="canWork && isActive" icon="warning" label="Limitación al alcance" @click="openWindow('limitation')"></UiButton>
            <UiButton v-if="canWork && isActive && ownDeclaration" :variant="ownDeclaration.declared_at ? 'outline' : 'primary'" icon="document" label="Declarar conflictos" @click="openWindow('conflict')"></UiButton>
            <UiButton v-if="directs && isPlanning && !audit.commitment_signed_at" variant="primary" icon="check" label="Firmar compromiso" :disabled="busy" @click="signCommitment"></UiButton>
            <UiButton v-if="directs && isPlanning && !missing.length" variant="primary" icon="check" label="Aprobar programa" :disabled="busy" @click="approve"></UiButton>
        </IaRecordHeader>
        <div v-if="canPlan && tab === 'planning'" class="flex justify-end"><UiFormStatus mode="editing" :dirty="hasChanges"></UiFormStatus></div>

        <UiTabs v-model="tab" :tabs="tabs">
            <template #panel-planning>
                <UiPanels>
                    <UiPanel title="Planeación">
                        <fieldset class="min-w-0" :disabled="!canPlan">
                            <UiFormGrid :columns="3">
                                <UiInput v-model="form.title" label="Nombre" required maxlength="300" class="ui-span-full"></UiInput>
                                <IaPersonField v-model="form.auditee" v-model:name="names.auditee" label="Responsable de la unidad" required class="ui-span-full"></IaPersonField>
                                <IaPersonField v-model="form.delegate" v-model:name="names.delegate" label="Delegado" empty="Quien más puede responder; opcional" class="ui-span-full"></IaPersonField>
                                <UiDateInput v-model="form.starts_on" label="Inicio" required></UiDateInput>
                                <UiDateInput v-model="form.ends_on" label="Fin" required></UiDateInput>
                                <UiDateInput v-model="form.opening_on" label="Reunión de apertura"></UiDateInput>
                                <UiDateInput v-model="form.period_from" label="Periodo desde"></UiDateInput>
                                <UiDateInput v-model="form.period_until" label="Periodo hasta"></UiDateInput>
                                <UiInput v-model.number="form.control_threshold" type="number" label="Diseño mínimo" hint="para probar un control" required min="1" max="100"></UiInput>
                                <UiTextarea v-model="form.objective" label="Objetivo" required :rows="3" maxlength="5000" class="ui-span-full"></UiTextarea>
                                <UiTextarea v-model="form.scope" label="Alcance" required :rows="3" maxlength="5000" class="ui-span-full"></UiTextarea>
                                <UiTextarea v-model="form.criteria" label="Criterios" hint="normas, procedimientos y políticas" required :rows="4" maxlength="10000" class="ui-span-full"></UiTextarea>
                                <UiTextarea v-model="form.understanding" label="Conocimiento de la unidad" hint="no lo ve el auditado" :rows="5" maxlength="20000" class="ui-span-full"></UiTextarea>
                            </UiFormGrid>
                        </fieldset>
                    </UiPanel>
                    <div class="flex flex-col gap-gap">
                        <UiPanel title="Equipo auditor">
                            <template v-if="directs && isActive" #actions><UiButton size="sm" icon="list" label="Cambiar" @click="openWindow('team')"></UiButton></template>
                            <UiDetails :items="memberItems"></UiDetails>
                        </UiPanel>
                        <UiPanel title="Cartas">
                            <UiDetails :items="letterItems"></UiDetails>
                        </UiPanel>
                    </div>
                </UiPanels>
            </template>

            <template #panel-risks>
                <div v-if="canRate"><UiButton icon="add" label="Riesgo" @click="openWindow('risk')"></UiButton></div>
                <UiTable :columns="RISK_COLUMNS" :rows="audit.risks" :openable="canRate" :removable="canRate" empty="Todavía no hay riesgos." @open="openWindow('risk', $event)" @remove="remove('risk', $event)">
                    <template #cell-design_rating="{ row }"><UiBadge v-if="row.control" :tone="row.is_testable ? 'success' : 'danger'" :label="row.design_rating"></UiBadge></template>
                </UiTable>
            </template>

            <template #panel-programme>
                <div v-if="canProgramme"><UiButton icon="add" label="Prueba" @click="openWindow('test')"></UiButton></div>
                <UiTable :columns="TEST_COLUMNS" :rows="audit.tests" :openable="opensPapers || canProgramme" empty="El programa todavía no tiene pruebas." @open="openTest">
                    <template #cell-name="{ row }"><span :title="row.procedure">{{ row.name }}</span><span class="ui-secondary">{{ row.kind_label }}</span></template>
                    <template #cell-sample="{ row }"><span :title="row.sampling_reason">{{ row.sample || row.population }}</span><span class="ui-secondary">{{ row.sampling_label }}</span></template>
                    <template #cell-result="{ row }"><UiBadge :tone="RESULT_BADGES[row.result as keyof typeof RESULT_BADGES]" :label="row.result_label"></UiBadge><span class="ui-secondary">{{ reviewState(row) }}</span></template>
                    <template #cell-actions="{ row }">
                        <span class="inline-flex gap-1" @dblclick.stop>
                            <UiButton v-if="opensPapers && !row.finished_at" size="sm" icon="list" icon-only title="Cambiar la prueba" label="Cambiar la prueba" @click="openWindow('test', row)"></UiButton>
                            <UiButton v-if="row.result === 'pending' && !row.documents.length" variant="danger-outline" size="sm" icon="trash" icon-only title="Eliminar" label="Eliminar" :disabled="busy" @click="remove('test', row)"></UiButton>
                        </span>
                    </template>
                </UiTable>
            </template>

            <template #panel-requests>
                <IaRequests :audit="number" :requests="audit.requests" :can-ask="canRate && (!!audit.commitment_signed_at || !isPlanning)" :today="options.today" @written="finish"></IaRequests>
            </template>

            <template #panel-findings>
                <IaFindings :audit="audit" :can-work="canWork" :directs="directs" :today="options.today" @written="finish"></IaFindings>
            </template>

            <!-- Kept in the page, not removed: what is being written stays when another tab is read. -->
            <template #panel-report>
                <IaReport ref="report" :audit="audit" :can-work="canWork" :directs="directs" :results="options.reportResults" @written="finish"></IaReport>
            </template>

            <template #panel-documents>
                <UiPanel title="Actas y otros documentos">
                    <div class="flex flex-col gap-gap">
                        <IaDocuments :documents="audit.documents" :url-for="(id) => audits.document({ audit: number, document: id }).url" :can-delete="canWork && isActive" empty="No hay documentos." @delete="removeDocument"></IaDocuments>
                        <template v-if="canWork && isActive">
                            <IaFilePicker v-model="files" :max-uploads="options.maxUploads"></IaFilePicker>
                            <div v-if="files.length"><UiButton variant="primary" icon="upload" label="Agregar" :disabled="busy" @click="attach"></UiButton></div>
                        </template>
                    </div>
                </UiPanel>
            </template>
        </UiTabs>

        <template #dialogs>
            <IaPaperDialog v-if="open === 'paper' && test" :audit="number" :test="test" :options="options" :can-work="canWork && status === 'execution'" @written="finish" @close="open = null"></IaPaperDialog>
            <UiModal v-if="open === 'team'" :model-value="true" size="lg" title="Equipo auditor" @update:model-value="open = null">
                <IaTeamPicker v-model="team" :auditors="candidates"></IaTeamPicker>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="saveTeam"></UiButton></template>
            </UiModal>
            <UiModal v-if="open === 'conflict'" :model-value="true" title="Conflictos de interés" @update:model-value="open = null">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info" message="Declare si algo compromete su independencia en esta auditoría. Déjelo vacío si no hay nada."></UiAlert>
                    <UiTextarea v-model="text" label="Conflicto" :rows="4" maxlength="1000"></UiTextarea>
                </div>
                <template #footer><UiButton variant="primary" icon="check" :label="text.trim() ? 'Declarar' : 'Declarar que no tengo'" :disabled="busy" @click="saveText"></UiButton></template>
            </UiModal>
            <UiModal v-if="open === 'limitation'" :model-value="true" title="Limitación al alcance" @update:model-value="open = null">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info" message="Qué no se pudo examinar y por qué. Saldrá en el informe."></UiAlert>
                    <UiTextarea v-model="text" label="Limitación" :rows="5" maxlength="5000"></UiTextarea>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="saveText"></UiButton></template>
            </UiModal>
            <IaRiskDialog v-if="open === 'risk'" :risk="risk" :attributes="options.controlAttributes" :threshold="audit.control_threshold" :busy="busy" @save="saveRisk" @close="open = null"></IaRiskDialog>
            <IaTestDialog v-if="open === 'test'" :test="test" :risks="audit.risks" :members="audit.members" :options="options" :busy="busy" @save="saveTest" @close="open = null"></IaTestDialog>
        </template>
    </DocumentManagement>
</template>
