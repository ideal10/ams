<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiDetails, UiFormGrid, UiModal, UiPanel, UiSelect, UiTable, UiTextarea, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaDocuments from '@/office/components/internal-audit/IaDocuments.vue';
import IaFilePicker from '@/office/components/internal-audit/IaFilePicker.vue';
import IaFindingData from '@/office/components/internal-audit/IaFindingData.vue';
import IaRecordHeader from '@/office/components/internal-audit/IaRecordHeader.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { shortDate } from '@/office/formatting/archive';
import * as mine from '@/routes/office/mipg/internal_audit/my_audits';
import { show as showPlan } from '@/routes/office/mipg/internal_audit/my_plans';
import { AUDIT_BADGES, CRITICALITY_BADGES, FINDING_BADGES, REQUEST_BADGES, type AuditFinding, type AuditSummary, type InformationRequest } from '@/office/types/internalAudit';

/** An audit as who is audited sees it. */
const props = defineProps<{ audit: AuditSummary & { pending: string[]; can_sign: boolean; can_answer: boolean; requests: InformationRequest[]; findings: AuditFinding[]; can_respond: boolean; needs_plan: boolean; reports: { version: number; issued_at: string; correction_reason: string }[] } }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const number = props.audit.number;

const headerItems = computed(() => [
    { label: 'Equipo auditor', value: props.audit.team },
    { label: 'Fechas', value: `${shortDate(props.audit.starts_on)} a ${shortDate(props.audit.ends_on)}` },
    ...(props.audit.opening_on ? [{ label: 'Reunión de apertura', value: shortDate(props.audit.opening_on) }] : []),
]);

const audited = computed(() => [
    { label: 'Objetivo', value: props.audit.objective, wide: true },
    { label: 'Alcance', value: props.audit.scope, wide: true },
    { label: 'Criterios', value: props.audit.criteria, wide: true },
    ...(props.audit.period_from || props.audit.period_until ? [{ label: 'Periodo', value: `${shortDate(props.audit.period_from) || '…'} a ${shortDate(props.audit.period_until) || '…'}` }] : []),
    { label: 'Carta de compromiso', value: `${props.audit.commitment_signed_by} · ${props.audit.commitment_signed_at}` },
    { label: 'Carta de representación', value: props.audit.representation_signed_at ? `${props.audit.representation_signed_by} · ${props.audit.representation_signed_at}` : 'Sin firmar' },
]);

const REPORT_COLUMNS: UiColumn[] = [
    { key: 'version', label: 'Versión', align: 'center', width: '6rem' },
    { key: 'issued_at', label: 'Emitido', align: 'center', nowrap: true },
    { key: 'correction_reason', label: 'Corrige' },
    { key: 'print', label: 'Imprimir', align: 'center', nowrap: true },
];
const FINDING_COLUMNS: UiColumn[] = [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'title', label: 'Hallazgo' },
    { key: 'criticality', label: 'Criticidad', align: 'center' },
    { key: 'responded_at', label: 'Su respuesta', format: (value, row) => (value ? (row.is_accepted ? 'Lo acepta' : 'No lo acepta') : 'Pendiente') },
    { key: 'status', label: 'Estado', align: 'center' },
];
const requestColumns = computed<UiColumn[]>(() => [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'description', label: 'Información' },
    { key: 'due_on', label: 'Fecha límite', align: 'center', nowrap: true },
    { key: 'answer', label: 'Lo entregado' },
    { key: 'status', label: 'Estado', align: 'center' },
    ...(props.audit.can_answer ? [{ key: 'actions', label: 'Acciones', align: 'center' as const }] : []),
]);
const acceptOptions = [{ value: '1', label: 'Sí' }, { value: '0', label: 'No' }];

async function sign() {
    if (await messages.confirm('¿Firmar la carta de representación?', 'Declara que la información que entregue será veraz, completa y oportuna, y que dará acceso al equipo auditor. Puede leerla antes en «Representación».')) {
        finish(await send(mine.sign_representation(number)));
    }
}

const current = ref<InformationRequest | null>(null);
const answerText = ref('');
const files = ref<File[]>([]);

async function finish(answer: Written | null) {
    if (answer) {
        await messages.success(answer.message);
        current.value = null;
        finding.value = null;
        router.reload();
    }
}

function openAnswer(request: InformationRequest) {
    if (props.audit.can_answer && request.is_pending) {
        current.value = request;
        answerText.value = request.answer ?? '';
        files.value = [];
    }
}

async function openPlan() {
    const answer = await send(mine.open_plan(number));
    if (answer?.id) {
        router.visit(showPlan(String(answer.id)).url);
    }
}

const finding = ref<AuditFinding | null>(null);
/** Empty until the person chooses. */
const accepts = ref<'' | '1' | '0'>('');

function openFinding(row: AuditFinding) {
    finding.value = row;
    accepts.value = row.is_accepted === null ? '' : row.is_accepted ? '1' : '0';
    answerText.value = row.response ?? '';
    files.value = [];
}

async function respond() {
    if (accepts.value === '') {
        messages.alert('Diga si acepta el hallazgo.');
        return;
    }
    finish(await send(mine.respond_finding({ audit: number, finding: finding.value!.id }), { is_accepted: accepts.value === '1', response: answerText.value, files: files.value }));
}

const saveAnswer = async () => finish(await send(mine.answer_request({ audit: number, information: current.value!.id }), { answer: answerText.value, files: files.value }));
</script>

<template>
    <DocumentManagement title="Mis auditorías" :search-href="mine.index().url" :back-href="mine.index().url">
        <UiAlert v-if="audit.pending.length" tone="warning" :message="`Pendiente: ${audit.pending.join('; ')}.`"></UiAlert>
        <IaRecordHeader :items="headerItems">
            <template #heading>
                <strong>{{ number }}</strong>
                <UiBadge :tone="AUDIT_BADGES[audit.status as keyof typeof AUDIT_BADGES]" :label="audit.status_label"></UiBadge>
                <span class="text-muted">{{ audit.title }}</span>
            </template>
            <UiButton as="a" icon="print" label="Anuncio" target="_blank" :href="mine.letter({ audit: number, letter: 'notice' }).url"></UiButton>
            <UiButton as="a" icon="print" label="Compromiso" target="_blank" :href="mine.letter({ audit: number, letter: 'commitment' }).url"></UiButton>
            <UiButton as="a" icon="print" label="Representación" target="_blank" :href="mine.letter({ audit: number, letter: 'representation' }).url"></UiButton>
            <UiButton v-if="audit.can_sign" variant="primary" icon="check" label="Firmar representación" :disabled="busy" @click="sign"></UiButton>
            <UiButton v-if="audit.needs_plan" variant="primary" icon="list" label="Formular plan de mejoramiento" :disabled="busy" @click="openPlan"></UiButton>
            <UiButton v-if="audit.improvement_plan" icon="list" :label="`Plan ${audit.improvement_plan}`" :href="showPlan(audit.improvement_plan).url"></UiButton>
        </IaRecordHeader>
        <UiPanel v-if="audit.reports.length" title="Informes" flush>
            <UiTable :columns="REPORT_COLUMNS" :rows="audit.reports" row-key="version" bare>
                <template #cell-print="{ row }">
                    <UiButton as="a" size="sm" icon="print" label="Ejecutivo" target="_blank" :href="mine.report({ audit: number, version: row.version, kind: 'executive' }).url"></UiButton>
                    <UiButton as="a" size="sm" icon="print" label="Detallado" target="_blank" :href="mine.report({ audit: number, version: row.version, kind: 'detailed' }).url"></UiButton>
                </template>
            </UiTable>
        </UiPanel>
        <UiPanel v-if="audit.findings.length" title="Hallazgos" flush>
            <template v-if="audit.answers_until" #actions><span class="text-muted">Reunión preliminar {{ shortDate(audit.preliminary_on) }} · plazo para responder {{ shortDate(audit.answers_until) }}</span></template>
            <UiTable :columns="FINDING_COLUMNS" :rows="audit.findings" openable bare @open="openFinding">
                <template #cell-criticality="{ row }"><UiBadge :tone="CRITICALITY_BADGES[row.criticality as keyof typeof CRITICALITY_BADGES]" :label="row.criticality_label"></UiBadge></template>
                <template #cell-status="{ row }"><UiBadge :tone="FINDING_BADGES[row.status as keyof typeof FINDING_BADGES]" :label="row.status_label"></UiBadge></template>
            </UiTable>
        </UiPanel>
        <UiPanel v-if="audit.requests.length" title="Información que le piden" flush>
            <UiTable :columns="requestColumns" :rows="audit.requests" openable bare @open="openAnswer">
                <template #cell-description="{ row }">{{ row.description }}<span v-if="row.status === 'returned'" class="ui-secondary">Falta: {{ row.return_reason }}</span></template>
                <template #cell-due_on="{ row }">{{ shortDate(row.due_on) }}<span v-if="row.is_late" class="ui-secondary">Vencida</span></template>
                <template #cell-answer="{ row }">{{ row.answer }}<IaDocuments :documents="row.documents" :url-for="(id) => mine.document({ audit: number, document: id }).url"></IaDocuments></template>
                <template #cell-status="{ row }"><UiBadge :tone="REQUEST_BADGES[row.status as keyof typeof REQUEST_BADGES]" :label="row.status_label"></UiBadge></template>
                <template #cell-actions="{ row }"><span @dblclick.stop><UiButton v-if="row.is_pending" variant="primary" size="sm" icon="upload" icon-only title="Entregar" label="Entregar" @click="openAnswer(row)"></UiButton></span></template>
            </UiTable>
        </UiPanel>
        <UiPanel title="Qué se va a auditar">
            <UiDetails :items="audited"></UiDetails>
        </UiPanel>

        <template #dialogs>
            <UiModal v-if="finding" :model-value="true" size="lg" :title="`Hallazgo ${finding.number} · ${finding.title}`" @update:model-value="finding = null">
                <div class="flex flex-col gap-gap">
                    <IaFindingData :finding="finding" :url-for="(id) => mine.document({ audit: number, document: id }).url"></IaFindingData>
                    <template v-if="audit.can_respond && finding.status === 'communicated'">
                        <UiFormGrid :columns="3">
                            <UiSelect v-model="accepts" label="¿Acepta el hallazgo?" required placeholder="Escoja" :options="acceptOptions"></UiSelect>
                            <UiTextarea v-model="answerText" :label="accepts === '0' ? 'Por qué no' : 'Comentario'" :required="accepts === '0'" :rows="4" maxlength="10000" class="ui-span-full"></UiTextarea>
                        </UiFormGrid>
                        <IaFilePicker v-model="files"></IaFilePicker>
                    </template>
                </div>
                <template v-if="audit.can_respond && finding.status === 'communicated'" #footer><UiButton variant="primary" icon="send" label="Responder" :disabled="busy" @click="respond"></UiButton></template>
            </UiModal>
            <UiModal v-if="current" :model-value="true" size="lg" :title="`Entregar la solicitud ${current.number}`" @update:model-value="current = null">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info" :message="current.description"></UiAlert>
                    <UiTextarea v-model="answerText" label="Respuesta" :rows="4" maxlength="5000"></UiTextarea>
                    <IaFilePicker v-model="files"></IaFilePicker>
                </div>
                <template #footer><UiButton variant="primary" icon="upload" label="Entregar" :disabled="busy" @click="saveAnswer"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
