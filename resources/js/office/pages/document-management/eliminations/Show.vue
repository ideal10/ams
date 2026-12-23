<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiDateInput, UiDocumentCard, UiFormGrid, UiInput, UiModal, UiTable, UiTabs, type UiColumn } from '@ideal10/stylebook';
import { openUrl } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { counted, shortDate } from '@/office/formatting/archive';
import { ELIMINATION_BADGES } from '@/office/formatting/archiveFiles';
import { show as showFile } from '@/routes/office/document_management/archive_files';
import * as eliminations from '@/routes/office/document_management/eliminations';
import type { ArchiveEliminationDetail, EliminationObservation } from '@/office/types/documentManagement';

/** The steps of an elimination, its files and the observations received. */
const props = defineProps<{ elimination: ArchiveEliminationDetail; isKeeper: boolean; today: string }>();

type Step = 'publish' | 'observe' | 'answer' | 'approve' | 'execute';

const DATE = { key: 'date', label: 'Fecha', type: 'date', length: undefined };

/** The window of each step: its fields are what its route takes. */
const STEPS: Record<Step, { title: string; button: string; help: string; fields: { key: string; label: string; type: string; length?: number }[] }> = {
    publish: {
        title: 'Publicar inventario', button: 'Registrar publicación', help: 'Publique primero el inventario en la página web de la entidad. Debe estar 60 días hábiles.',
        fields: [DATE, { key: 'place', label: 'Dirección web', type: 'text', length: 300 }],
    },
    observe: {
        title: 'Registrar observación', button: 'Guardar', help: 'Mientras tenga observaciones sin responder no se puede aprobar.',
        fields: [DATE, { key: 'person', label: 'Quién la hace', type: 'text', length: 200 }, { key: 'text', label: 'Observación', type: 'text', length: 1000 }],
    },
    answer: { title: 'Responder observación', button: 'Guardar', help: 'La respuesta sale en el acta.', fields: [{ key: 'text', label: 'Respuesta', type: 'text', length: 1000 }] },
    approve: {
        title: 'Registrar acta de aprobación', button: 'Aprobar', help: 'El acta del Comité Institucional de Gestión y Desempeño, posterior a la publicación.',
        fields: [DATE, { key: 'record', label: 'Número del acta', type: 'text', length: 50 }],
    },
    execute: {
        title: 'Ejecutar eliminación', button: 'Eliminar expedientes', help: 'Borra los archivos electrónicos y no se puede deshacer. Se conservan la ficha, el inventario y el acta.',
        fields: [{ key: 'method', label: 'Cómo se destruyó el papel y se borraron los archivos', type: 'text', length: 300 }],
    },
};

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canOpenFiles = can('document_management.archive_files.view');
const writes = props.isKeeper && can('document_management.archive_eliminations.manage');
const number = props.elimination.number;

const tab = ref<'files' | 'observations'>('files');
const step = ref<Step | null>(null);
const values = ref<Record<string, string>>({});
/** The observation the window answers. */
const observationId = ref('');

const FILE_COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Expediente', align: 'center', nowrap: true, fit: true },
    { key: 'subject', label: 'Serie y asunto', secondary: 'series_text' },
    { key: 'dependency_name', label: 'Dependencia' },
    { key: 'extreme_dates', label: 'Fechas extremas', align: 'center', nowrap: true, fit: true },
    { key: 'folios', label: 'Folios', align: 'center', fit: true },
    { key: 'box', label: 'Caja', align: 'center', fit: true },
    { key: 'folder', label: 'Carpeta', align: 'center', fit: true },
    { key: 'result', label: 'Resultado' },
];

const OBSERVATION_COLUMNS: UiColumn[] = [
    { key: 'date', label: 'Fecha', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'person', label: 'Quién' },
    { key: 'text', label: 'Observación' },
    { key: 'answer', label: 'Respuesta' },
];

const status = computed(() => props.elimination.status);
const isPrintable = computed(() => status.value !== 'annulled' && !props.elimination.hidden);
const excludes = computed(() => writes && ['proposed', 'published'].includes(status.value));
const answers = computed(() => writes && status.value === 'published');
const help = computed(() => ({
    proposed: 'Imprima el inventario, publíquelo en la página web de la entidad y registre la publicación.',
    published: `Recibe observaciones hasta el ${shortDate(props.elimination.published_until)}. Después se registra el acta del Comité.`,
    approved: 'El Comité la aprobó. Destruya el papel y ejecute la eliminación.',
    executed: `Eliminados: ${props.elimination.method}`,
    annulled: `Anulada: ${props.elimination.annulment_reason}`,
}[status.value]));
const documentData = computed(() => [
    { label: 'Eliminación', value: props.elimination.number },
    { label: 'Motivo', value: props.elimination.reason, wide: true },
    { label: 'Propuesta', value: `${props.elimination.proposed_at} · ${props.elimination.proposed_by}` },
    ...(props.elimination.published_from ? [{ label: 'Publicada', value: `${shortDate(props.elimination.published_from)} a ${shortDate(props.elimination.published_until)}` }] : []),
    ...(props.elimination.record_number ? [{ label: 'Acta', value: `${props.elimination.record_number} · ${shortDate(props.elimination.record_date)}` }] : []),
    ...(props.elimination.finished_at ? [{ label: props.elimination.status_label, value: `${props.elimination.finished_at} · ${props.elimination.finished_by}` }] : []),
]);
const fileRows = computed(() => props.elimination.files.map((file) => ({
    ...file,
    series_text: `${file.series_code} ${file.series_name}`,
    extreme_dates: `${shortDate(file.first_date)} ${shortDate(file.last_date)}`.trim(),
    folios: file.folios || '',
})));
const tabs = computed(() => [
    { key: 'files', label: 'Expedientes', count: props.elimination.files.length },
    { key: 'observations', label: 'Observaciones', count: props.elimination.observations.length },
]);
const isStepOpen = computed({
    get: () => step.value !== null,
    set: (value: boolean) => {
        if (!value) {
            step.value = null;
        }
    },
});
const keptLabel = computed(() => ({ executed: 'Eliminado', annulled: 'Se conserva' } as Record<string, string>)[status.value] ?? 'Por eliminar');

function openStep(name: Step, initial: Record<string, string> = {}) {
    values.value = { ...Object.fromEntries(STEPS[name].fields.map(({ key, type }) => [key, type === 'date' ? props.today : ''])), ...initial };
    step.value = name;
}

function openAnswer(observation: EliminationObservation) {
    observationId.value = observation.id;
    openStep('answer', { text: observation.answer });
}

async function finish(answer: Written | null) {
    if (answer) {
        await messages.success(answer.message);
        step.value = null;
        router.reload();
    }
}

async function saveStep() {
    if (!step.value) {
        return;
    }
    if (Object.values(values.value).some((value) => !value.trim())) {
        messages.alert('Complete todos los campos.');
        return;
    }
    if (step.value === 'execute' && !(await messages.confirm(`¿Eliminar ${counted(props.elimination.files_count, 'expediente')}?`, 'Los archivos electrónicos se borran y no se pueden recuperar desde Ideal 10.'))) {
        return;
    }
    finish(await send(step.value === 'answer' ? eliminations.answer({ elimination: number, observation: observationId.value }) : eliminations[step.value](number), values.value));
}

async function exclude(file: string) {
    const reason = await messages.ask(`¿Excluir el expediente ${file}?`, 'Motivo. Se conserva en el archivo', { button: 'Excluir' });
    if (reason) {
        finish(await send(eliminations.exclude(number), { file, reason }));
    }
}

async function annul() {
    const reason = await messages.ask('¿Anular la eliminación?', 'Motivo. Los expedientes se conservan', { button: 'Anular' });
    if (reason) {
        finish(await send(eliminations.annul(number), { reason }));
    }
}

const purge = async () => finish(await send(eliminations.purge(number)));

function openFile(file: string) {
    if (canOpenFiles) {
        openUrl(showFile(file).url, '_blank');
    }
}
</script>

<template>
    <DocumentManagement title="Disposición final" :create-href="isKeeper ? eliminations.create().url : undefined" create-route="office.document_management.eliminations.create" :search-href="eliminations.index().url" :back-href="eliminations.index().url">
        <p class="text-note text-muted">{{ help }}</p>
        <UiDocumentCard :status="{ label: elimination.status_label, tone: ELIMINATION_BADGES[elimination.status] }" :data="documentData"></UiDocumentCard>
        <div class="flex flex-wrap items-center gap-2">
            <UiButton v-if="writes && ['proposed', 'published', 'approved'].includes(status)" variant="danger-outline" icon="ban" label="Anular" :disabled="busy" @click="annul"></UiButton>
            <template v-if="isPrintable">
                <UiButton as="a" icon="print" label="Acta" :href="eliminations.record(number).url" target="_blank" rel="noopener"></UiButton>
                <UiButton as="a" icon="list" label="Inventario" :href="eliminations.inventory(number).url" target="_blank" rel="noopener"></UiButton>
            </template>
            <UiButton v-if="answers" icon="edit" label="Observación" @click="openStep('observe')"></UiButton>
            <UiButton v-if="writes && status === 'proposed'" variant="primary" icon="upload" label="Publicar" @click="openStep('publish')"></UiButton>
            <UiButton v-if="answers" variant="primary" icon="check" label="Aprobar" @click="openStep('approve')"></UiButton>
            <UiButton v-if="writes && status === 'approved'" variant="primary" icon="trash" label="Ejecutar" @click="openStep('execute')"></UiButton>
            <UiButton v-if="writes && elimination.pending_deletion" variant="primary" icon="refresh" label="Reintentar borrado" :disabled="busy" @click="purge"></UiButton>
        </div>
        <UiAlert v-if="elimination.hidden" tone="warning">Hay {{ elimination.hidden }} expedientes que no puede ver. El acta y el inventario los imprime el encargado del archivo.</UiAlert>
        <UiAlert v-if="elimination.pending_deletion" tone="warning">Quedan {{ elimination.pending_deletion }} archivos electrónicos sin borrar del servidor.</UiAlert>

        <UiTabs v-model="tab" :tabs="tabs" label="Eliminación">
            <template #panel-files>
                <UiTable :columns="FILE_COLUMNS" :rows="fileRows" :openable="canOpenFiles" @open="openFile($event.number)">
                    <template #cell-folios="{ row }">{{ row.folios }}<span v-if="row.electronic_count" class="ui-secondary">{{ row.electronic_count }} electrónicos</span></template>
                    <template #cell-result="{ row }">
                        <template v-if="row.excluded_reason">Excluido<span class="ui-secondary">{{ row.excluded_reason }}</span></template>
                        <UiButton v-else-if="excludes" variant="danger-outline" size="sm" label="Excluir" :disabled="busy" @click="exclude(row.number)"></UiButton>
                        <template v-else>{{ keptLabel }}</template>
                    </template>
                </UiTable>
            </template>
            <template #panel-observations>
                <UiTable :columns="OBSERVATION_COLUMNS" :rows="elimination.observations" empty="No hay observaciones.">
                    <template #cell-answer="{ row }">
                        {{ row.answer }}
                        <UiButton v-if="answers" variant="link" size="sm" :label="row.answer ? 'Cambiar' : 'Responder'" @click="openAnswer(row)"></UiButton>
                    </template>
                </UiTable>
            </template>
        </UiTabs>

        <UiModal v-model="isStepOpen" size="lg" :title="step ? STEPS[step].title : ''">
            <template v-if="step">
                <p class="mb-3 text-note text-muted">{{ STEPS[step].help }}</p>
                <UiFormGrid :columns="2">
                    <template v-for="field in STEPS[step].fields" :key="field.key">
                        <UiDateInput v-if="field.type === 'date'" :id="`step-${field.key}`" v-model="values[field.key]" :label="field.label" required :max="today"></UiDateInput>
                        <UiInput v-else :id="`step-${field.key}`" v-model="values[field.key]" class="ui-span-2" :label="field.label" required :type="field.type" :maxlength="field.length"></UiInput>
                    </template>
                </UiFormGrid>
            </template>
            <template v-if="step" #footer>
                <UiButton variant="primary" icon="check" :label="STEPS[step].button" :disabled="busy" @click="saveStep"></UiButton>
            </template>
        </UiModal>
    </DocumentManagement>
</template>
