<script setup lang="ts">
import { UiAlert, UiButton, UiFormGrid, UiFormStatus, UiInput, UiPanel, UiSelect, UiTable, UiTextarea, type UiColumn } from '@ideal10/stylebook';
import { computed, ref, watch } from 'vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import * as audits from '@/routes/office/mipg/internal_audit/audits';
import type { AuditDetail } from '@/office/types/internalAudit';

/** The report of an audit: the version being written and those already issued. */
const props = defineProps<{ audit: AuditDetail; canWork: boolean; directs: boolean; results: Record<string, string> }>();
const emit = defineEmits<{ written: [answer: Written | null] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const number = props.audit.number;
const issued = computed(() => props.audit.reports.filter(({ issued_at: day }) => day));
const pending = computed(() => props.audit.reports.find(({ issued_at: day }) => !day));
/** It is written after the findings are communicated, and once issued only as a correction. */
const canWrite = computed(() => props.canWork && (props.audit.status === 'communication' || !!pending.value));
const confirmed = computed(() => props.audit.findings.filter(({ status }) => status === 'confirmed'));

const resultOptions = computed(() => Object.entries(props.results).map(([value, label]) => ({ value, label })));
const issuedColumns: UiColumn[] = [
    { key: 'version', label: 'Versión', align: 'center', width: '6rem' },
    { key: 'issued_at', label: 'Emitido', align: 'center', nowrap: true },
    { key: 'issued_by', label: 'Por' },
    { key: 'correction_reason', label: 'Corrige' },
    { key: 'print', label: 'Imprimir', align: 'center', nowrap: true },
];

const draft = () => {
    const report = pending.value;

    return {
        strengths: report?.strengths ?? '', result: report?.result ?? '', conclusion: report?.conclusion ?? '', benefit: report?.benefit ?? '', without_plan_reason: report?.without_plan_reason ?? '',
        recipients: report?.recipients || 'Representante legal y Comité Institucional de Coordinación de Control Interno', summaries: Object.fromEntries(confirmed.value.map(({ id }) => [id, report?.summaries[id] ?? ''])),
    };
};
const form = ref(draft());
const { hasChanges, markSaved } = useUnsavedChanges(() => form.value, () => canWrite.value);
defineExpose({ hasChanges });

watch(() => props.audit, () => {
    form.value = draft();
    markSaved();
});

async function save() {
    const answer = await send(audits.save_report(number), form.value);
    if (answer) {
        markSaved();
    }
    emit('written', answer);
}

async function issue() {
    if (hasChanges.value) {
        messages.alert('Guarde primero los cambios del informe.');
    } else if (await messages.confirm('¿Emitir el informe?', 'Ya no se cambia y el auditado lo ve. Una corrección será otra versión.')) {
        emit('written', await send(audits.issue_report(number)));
    }
}

async function correct() {
    const reason = await messages.ask('¿Corregir el informe?', 'Qué se corrige', { button: 'Crear otra versión', maxlength: 1000, missing: 'Escriba qué se corrige.' });
    if (reason) {
        emit('written', await send(audits.correct_report(number), { reason }));
    }
}

const printed = (version: number, kind: 'executive' | 'detailed') => audits.report({ audit: number, version, kind }).url;
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col gap-gap">
        <div class="flex flex-wrap items-center gap-1">
            <UiFormStatus v-if="canWrite" mode="editing" :dirty="hasChanges"></UiFormStatus>
            <template v-if="pending">
                <UiButton icon="print" label="Borrador ejecutivo" as="a" target="_blank" :href="printed(pending.version, 'executive')"></UiButton>
                <UiButton icon="print" label="Borrador detallado" as="a" target="_blank" :href="printed(pending.version, 'detailed')"></UiButton>
            </template>
            <UiButton v-if="canWrite" :variant="pending ? 'outline' : 'primary'" icon="check" label="Guardar informe" :disabled="busy" @click="save"></UiButton>
            <UiButton v-if="directs && pending" variant="primary" icon="check" label="Emitir" :disabled="busy" @click="issue"></UiButton>
            <UiButton v-if="directs && issued.length && !pending" icon="list" label="Corregir" :disabled="busy" @click="correct"></UiButton>
        </div>
        <div class="flex min-h-0 flex-1 flex-col gap-gap overflow-y-auto">
            <UiPanel v-if="issued.length" title="Informes emitidos" flush>
                <UiTable :columns="issuedColumns" :rows="issued" bare>
                    <template #cell-print="{ row }">
                        <UiButton variant="link" size="sm" icon="print" label="Ejecutivo" as="a" target="_blank" :href="printed(row.version, 'executive')"></UiButton>
                        <UiButton variant="link" size="sm" icon="print" label="Detallado" as="a" target="_blank" :href="printed(row.version, 'detailed')"></UiButton>
                    </template>
                </UiTable>
            </UiPanel>
            <UiPanel v-if="canWrite" :title="pending && pending.version > 1 ? `Versión ${pending.version}: ${pending.correction_reason}` : 'Informe'">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info" message="El objetivo, el alcance, los riesgos y los hallazgos confirmados salen de la auditoría."></UiAlert>
                    <UiFormGrid :columns="3">
                        <UiSelect id="report-result" v-model="form.result" label="Resultado" placeholder="Escoja" :options="resultOptions" required></UiSelect>
                        <UiInput id="report-recipients" v-model="form.recipients" class="ui-span-2" label="Destinatarios" :maxlength="1000" required></UiInput>
                        <UiTextarea id="report-conclusion" v-model="form.conclusion" class="ui-span-full" label="Conclusión" hint="sobre la gestión de riesgos y el control de la unidad" :rows="4" maxlength="10000" required></UiTextarea>
                        <UiTextarea id="report-strengths" v-model="form.strengths" class="ui-span-full" label="Fortalezas" :rows="3" maxlength="10000"></UiTextarea>
                        <UiTextarea id="report-benefit" v-model="form.benefit" class="ui-span-full" label="Beneficio de la auditoría" hint="lo que la unidad ya corrigió" :rows="3" maxlength="10000"></UiTextarea>
                        <UiTextarea
                            v-for="finding in confirmed"
                            :id="`summary-${finding.id}`"
                            :key="finding.id"
                            v-model="form.summaries[finding.id]"
                            class="ui-span-full"
                            :label="`Resumen del hallazgo ${finding.number}: ${finding.title}`"
                            :rows="2"
                            maxlength="3000"
                            required
                        ></UiTextarea>
                        <UiInput v-if="confirmed.length" id="report-without" v-model="form.without_plan_reason" class="ui-span-full" label="Por qué se emite sin plan de mejoramiento" hint="solo si la unidad no lo envió" :maxlength="1000"></UiInput>
                    </UiFormGrid>
                </div>
            </UiPanel>
            <UiAlert v-if="!issued.length && !canWrite" tone="info" message="El informe se escribe después de comunicar los hallazgos."></UiAlert>
        </div>
    </div>
</template>
