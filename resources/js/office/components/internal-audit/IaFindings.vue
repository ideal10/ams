<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import type { UiColumn, UiTone } from '@ideal10/stylebook';
import { UiAlert, UiBadge, UiButton, UiDateInput, UiFormGrid, UiInput, UiSelect, UiTable, UiTextarea } from '@ideal10/stylebook';
import Modal from '@/shared/components/Modal.vue';
import IaFindingData from '@/office/components/internal-audit/IaFindingData.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { shortDate } from '@/office/formatting/archive';
import * as audits from '@/routes/office/mipg/internal_audit/audits';
import { FINDING_PARTS, type AuditDetail, type AuditFinding } from '@/office/types/internalAudit';

/** The findings of an audit: written, presented to who is audited and decided. */
const props = defineProps<{ audit: AuditDetail; canWork: boolean; directs: boolean; today: string }>();
const emit = defineEmits<{ written: [answer: Written | null] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const number = props.audit.number;
const canWrite = computed(() => props.canWork && ['execution', 'communication'].includes(props.audit.status));
const hasDrafts = computed(() => props.audit.findings.some(({ status }) => status === 'draft'));
const canCommunicate = computed(() => props.directs && (props.audit.status === 'execution' || (props.audit.status === 'communication' && hasDrafts.value)));

const SCALE = ['Muy baja', 'Baja', 'Media', 'Alta', 'Muy alta'];
const scaleOptions = SCALE.map((name, index) => ({ value: index + 1, label: `${index + 1} · ${name}` }));
const FINDING_TONES: Record<AuditFinding['status'], UiTone> = { draft: 'neutral', communicated: 'warning', confirmed: 'danger', withdrawn: 'success' };
const CRITICALITY_TONES: Record<AuditFinding['criticality'], UiTone> = { very_low: 'success', low: 'success', medium: 'warning', high: 'danger', very_high: 'danger' };
const columns = computed<UiColumn[]>(() => [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'title', label: 'Hallazgo' },
    { key: 'test_number', label: 'Prueba', align: 'center', width: '5rem' },
    { key: 'criticality', label: 'Criticidad', align: 'center', width: '8rem' },
    { key: 'response', label: 'Respuesta' },
    { key: 'status', label: 'Estado', align: 'center', width: '9rem' },
    ...(canWrite.value ? [{ key: 'actions', label: 'Acciones', align: 'center' as const, width: '6rem' }] : []),
]);
const isEditing = ref(false);
const isCommunicating = ref(false);
const viewed = ref<AuditFinding | null>(null);
const current = ref<AuditFinding | null>(null);
const blank = { test: '', title: '', criterion: '', condition: '', cause: '', effect: '', recommendation: '', probability: 3, impact: 3, is_materialized: false };
const form = reactive({ ...blank });
const dates = reactive({ meeting_on: '', answers_until: '' });

function open(finding: AuditFinding | null) {
    if (finding && (finding.status !== 'draft' || !canWrite.value)) {
        viewed.value = finding;
        return;
    }
    current.value = finding;
    Object.assign(form, finding ? { ...Object.fromEntries(Object.keys(blank).map((key) => [key, finding[key as keyof AuditFinding]])), test: finding.test ?? '' } : blank);
    isEditing.value = true;
}

/** The criterion of the test is the one of its finding, until it is written. */
function chooseTest(test: string) {
    form.test = test;
    form.criterion ||= props.audit.tests.find(({ id }) => id === form.test)?.criterion ?? '';
}

async function save() {
    const answer = await send(current.value ? audits.update_finding({ audit: number, finding: current.value.id }) : audits.store_finding(number), { ...form, test: form.test || null });
    isEditing.value = !answer;
    emit('written', answer);
}

async function remove(finding: AuditFinding) {
    if (await messages.confirm(`¿Eliminar el hallazgo ${finding.number}?`)) {
        emit('written', await send(audits.delete_finding({ audit: number, finding: finding.id })));
    }
}

function openCommunication() {
    Object.assign(dates, { meeting_on: props.audit.preliminary_on ?? props.today, answers_until: '' });
    isCommunicating.value = true;
}

async function communicate() {
    const answer = await send(audits.communicate(number), { ...dates });
    isCommunicating.value = !answer;
    emit('written', answer);
}

async function decide(finding: AuditFinding, isConfirmed: boolean) {
    const needsReason = !isConfirmed || finding.is_accepted === false;
    const title = isConfirmed ? `¿Confirmar el hallazgo ${finding.number}?` : `¿Retirar el hallazgo ${finding.number}?`;
    const reason = needsReason ? await messages.ask(title, 'Motivo', { button: isConfirmed ? 'Confirmar' : 'Retirar', maxlength: 2000 }) : (await messages.confirm(title) ? '' : null);
    if (reason !== null) {
        const answer = await send(audits.decide_finding({ audit: number, finding: finding.id }), { is_confirmed: isConfirmed, reason });
        viewed.value = answer ? null : viewed.value;
        emit('written', answer);
    }
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <UiAlert v-if="audit.answers_until" tone="info">Reunión preliminar: {{ shortDate(audit.preliminary_on) }}. El auditado responde hasta el {{ shortDate(audit.answers_until) }}.</UiAlert>
        <div v-if="canWrite" class="flex flex-wrap items-center gap-1">
            <UiButton icon="add" label="Hallazgo" @click="open(null)"></UiButton>
            <UiButton v-if="canCommunicate" variant="primary" icon="upload" label="Comunicar resultados" @click="openCommunication"></UiButton>
        </div>
        <UiTable openable open-text="Doble clic para abrirlo" :columns="columns" :rows="audit.findings" empty="No hay hallazgos." @open="open">
            <template #cell-criticality="{ row }"><UiBadge :tone="CRITICALITY_TONES[(row as AuditFinding).criticality]" :label="row.criticality_label"></UiBadge></template>
            <template #cell-response="{ row }">{{ row.responded_at ? (row.is_accepted ? 'Lo acepta' : 'No lo acepta') : '' }}</template>
            <template #cell-status="{ row }"><UiBadge :tone="FINDING_TONES[(row as AuditFinding).status]" :label="row.status_label"></UiBadge></template>
            <template #cell-actions="{ row }"><span @dblclick.stop @keydown.enter.stop><UiButton v-if="row.status === 'draft'" size="sm" variant="danger-outline" icon="trash" icon-only title="Eliminar" :disabled="busy" @click="remove(row)"></UiButton></span></template>
        </UiTable>

        <Modal v-if="viewed" :model-value="true" size="lg" :title="`Hallazgo ${viewed.number} · ${viewed.title}`" @update:model-value="viewed = null">
            <IaFindingData :finding="viewed" :url-for="(id) => audits.document({ audit: number, document: id }).url"></IaFindingData>
            <template v-if="canWork && audit.status === 'communication' && viewed.status !== 'draft'" #footer>
                <UiButton v-if="viewed.status !== 'withdrawn'" icon="ban" label="Retirar" :disabled="busy" @click="decide(viewed, false)"></UiButton>
                <UiButton v-if="viewed.status !== 'confirmed'" variant="primary" icon="check" label="Confirmar" :disabled="busy" @click="decide(viewed, true)"></UiButton>
            </template>
        </Modal>
        <Modal v-if="isEditing" :model-value="true" size="lg" :title="current ? `Hallazgo ${current.number}` : 'Nuevo hallazgo'" @update:model-value="isEditing = false">
            <UiFormGrid :columns="2">
                <UiInput v-model="form.title" class="ui-span-full" label="Título" required :maxlength="300"></UiInput>
                <UiSelect :model-value="form.test" class="ui-span-full" label="Prueba" :options="[{ value: '', label: 'Ninguna' }, ...audit.tests.map((test) => ({ value: test.id, label: `${test.number}. ${test.name}` }))]" @update:model-value="chooseTest($event as string)"></UiSelect>
                <UiTextarea v-for="(label, key) in FINDING_PARTS" :key="key" v-model="form[key]" class="ui-span-full" :label="label" required :rows="3" :maxlength="10000"></UiTextarea>
                <UiSelect v-model="form.probability" label="Probabilidad" required :options="scaleOptions"></UiSelect>
                <UiSelect v-model="form.impact" label="Impacto" required :options="scaleOptions"></UiSelect>
                <UiSelect v-model="form.is_materialized" label="¿El riesgo ya ocurrió?" :options="[{ value: false, label: 'No' }, { value: true, label: 'Sí' }]"></UiSelect>
            </UiFormGrid>
            <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="save"></UiButton></template>
        </Modal>
        <Modal v-if="isCommunicating" :model-value="true" size="md" title="Comunicar resultados" @update:model-value="isCommunicating = false">
            <div class="flex flex-col gap-2">
                <UiAlert tone="info">{{ hasDrafts ? 'El auditado verá los hallazgos y podrá responderlos. Ya no se cambian: se confirman o se retiran.' : 'La auditoría no tiene hallazgos: pasa a comunicación sin ellos.' }}</UiAlert>
                <UiDateInput v-model="dates.meeting_on" label="Reunión preliminar" required></UiDateInput>
                <UiDateInput v-model="dates.answers_until" label="Plazo para responder" required :min="today"></UiDateInput>
            </div>
            <template #footer><UiButton variant="primary" icon="upload" label="Comunicar" :disabled="busy" @click="communicate"></UiButton></template>
        </Modal>
    </div>
</template>
