<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { openUrl } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { UiAlert, UiBadge, UiButton, UiEmpty, UiFormRow, UiInput, UiPanel, UiSegmented, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import QdDocumentDialog from '@/office/components/quality-documents/QdDocumentDialog.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { plain, shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/mipg';
import { bring, bring_files, excel, file, show } from '@/routes/office/mipg/quality_documents';
import { QUALITY_BADGES, type QualityDocumentRow, type QualityOption, type QualityProcessOption, type QualityStatus, type QualityTypeOption } from '@/office/types/qualityDocuments';

/** The quality documents, as a list or as the master list by process or type. */
const props = defineProps<{
    documents: QualityDocumentRow[]; statuses: Record<QualityStatus, string>; processes: QualityProcessOption[]; types: QualityTypeOption[]; policies: QualityOption[]; pendingFiles: number; today: string;
}>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canManage = can('mipg.quality_documents.manage');

/** The one of the documents that have none. */
const NO_PROCESS = 'none';
const filters = reactive({ search: '', process: new URLSearchParams(window.location.search).get('process') ?? '', type: '', status: '' as QualityStatus | '' });
const groupBy = ref<'none' | 'process' | 'type'>('none');
const GROUPS = { none: 'Lista', process: 'Por proceso', type: 'Por tipo' };

const matching = computed(() => props.documents.filter((row) => (!filters.process || String(row.process_number ?? NO_PROCESS) === filters.process)
    && (!filters.type || String(row.type_number) === filters.type)
    && plain(`${row.code} ${row.alternate_code} ${row.title} ${row.process_name} ${row.responsible_name}`).includes(plain(filters.search))));
const shown = computed(() => matching.value.filter(({ status }) => !filters.status || status === filters.status));
const statusButtons = computed(() => [
    { key: '' as const, label: 'Todos', count: matching.value.length },
    ...(Object.entries(props.statuses) as [QualityStatus, string][]).map(([key, label]) => ({ key, label, count: matching.value.filter(({ status }) => status === key).length })),
]);
const withoutProcess = computed(() => props.documents.filter(({ process_number: number }) => number === null).length);

const groups = computed(() => {
    if (groupBy.value === 'none') {
        return [{ name: '', rows: shown.value }];
    }
    const found = new Map<string, QualityDocumentRow[]>();
    shown.value.forEach((row) => {
        const name = groupBy.value === 'process' ? row.process_name || 'Sin proceso' : row.type_name;
        found.set(name, [...(found.get(name) ?? []), row]);
    });

    return [...found].map(([name, rows]) => ({ name, rows }));
});

const processOptions = computed(() => [
    { value: '', label: 'Todos' },
    ...props.processes.map(({ number, name }) => ({ value: String(number), label: name })),
    ...(withoutProcess.value ? [{ value: NO_PROCESS, label: 'Sin proceso' }] : []),
]);
const typeOptions = computed(() => [{ value: '', label: 'Todos' }, ...props.types.map(({ number, name }) => ({ value: String(number), label: name }))]);
const groupOptions = Object.entries(GROUPS).map(([value, label]) => ({ value, label }));
const statusOptions = computed(() => statusButtons.value.map(({ key, label, count }) => ({ value: key, label, count })));
/** The tone of the status: the badge name without its prefix. */
const toneOf = (status: QualityStatus) => QUALITY_BADGES[status];

const columns: UiColumn[] = [
    { key: 'code', label: 'Código', nowrap: true, secondary: 'alternate_code' },
    { key: 'title', label: 'Título' },
    { key: 'process_name', label: 'Proceso' },
    { key: 'version', label: 'Versión', align: 'center' },
    { key: 'approved_on', label: 'Aprobado', align: 'center', nowrap: true },
    { key: 'responsible_name', label: 'Responsable' },
    { key: 'status', label: 'Estado', align: 'center', fit: true },
    { key: 'file', label: 'Archivo', align: 'center', fit: true },
];

const isCreating = ref(false);
const open = (row: QualityDocumentRow) => router.visit(show(row.code).url);
const fileUrl = (row: QualityDocumentRow) => file({ document: row.code, number: row.number }).url;

async function created(answer: Written) {
    isCreating.value = false;
    await messages.success(answer.message, 'Guardado');
    router.visit(show(String(answer.id)).url);
}

const left = ref(props.pendingFiles);

/** A few files go in each request, until none is left or one fails. */
async function bringFiles(): Promise<boolean> {
    while (left.value > 0) {
        const answer = await send<{ pending_files: number }>(bring_files());
        if (!answer) {
            return false;
        }
        left.value = answer.pending_files;
    }

    return true;
}

async function bringAll() {
    const text = props.processes.length
        ? 'Se copian los que falten, con sus archivos. Los que ya están aquí no cambian, ni tampoco los de Ideal 10.'
        : 'Todavía no hay procesos: los documentos llegarán sin el suyo. Es mejor traer primero los procesos, en la pantalla Procesos.';
    if (!await messages.confirm('¿Traer los documentos de Ideal 10?', text)) {
        return;
    }
    const answer = await send<Written & { pending_files: number }>(bring());
    if (answer) {
        left.value = answer.pending_files;
        if (await bringFiles()) {
            await messages.success(answer.message);
        }
        router.reload();
    }
}

async function resumeFiles() {
    if (await bringFiles()) {
        await messages.success('Se copiaron los archivos que faltaban.');
    }
    router.reload();
}
</script>

<template>
    <DocumentManagement title="Documentos de Calidad" :enable-create="canManage && documents.length > 0" enable-excel-export :back-href="moduleIndex().url" @create="isCreating = true" @excel-export="openUrl(excel({ query: { ...filters } }).url, '_blank')">
        <UiAlert v-if="left && canManage" tone="warning">
            <span>Archivos por copiar de Ideal 10: {{ left }}.</span>
            <template #actions><UiButton size="sm" icon="download" label="Copiar archivos" :disabled="busy" @click="resumeFiles"></UiButton></template>
        </UiAlert>
        <UiAlert v-if="withoutProcess && canManage" tone="warning">
            <span>Documentos sin proceso: {{ withoutProcess }}. Ábralos y use «Corregir» para asignarlo.</span>
            <template #actions><UiButton size="sm" label="Verlos" @click="filters.process = NO_PROCESS"></UiButton></template>
        </UiAlert>
        <UiFormRow>
            <UiInput id="quality-search" v-model="filters.search" type="search" label="Buscar" placeholder="Código, título, proceso o responsable" class="ui-span-2"></UiInput>
            <UiSelect id="quality-process" v-model="filters.process" label="Proceso" :options="processOptions" class="ui-span-2"></UiSelect>
            <UiSelect id="quality-type" v-model="filters.type" label="Tipo" :options="typeOptions"></UiSelect>
            <UiSelect id="quality-group" v-model="groupBy" label="Ver" :options="groupOptions"></UiSelect>
            <UiButton v-if="canManage" :variant="documents.length ? 'outline' : 'primary'" icon="download" label="Traer de Ideal 10" title="Copia los documentos que falten" :disabled="busy" @click="bringAll"></UiButton>
        </UiFormRow>
        <UiSegmented v-model="filters.status" aria-label="Estado" :options="statusOptions"></UiSegmented>

        <div class="flex min-h-0 flex-1 flex-col gap-gap overflow-auto">
            <UiPanel v-for="group in groups" :key="group.name" flush :title="group.name" :count="group.name ? group.rows.length : null">
                <UiTable :columns="columns" :rows="group.rows" openable open-text="Doble clic para abrirlo" :empty="documents.length ? 'Nada coincide con la búsqueda.' : 'Todavía no se han traído los documentos de Ideal 10.'" @open="open">
                    <template #cell-title="{ row }">
                        {{ row.title }}<span class="ui-secondary">{{ row.type_name }}<template v-if="row.policy_name"> · {{ row.policy_name }}</template></span>
                    </template>
                    <template #cell-process_name="{ row }">{{ row.process_name || '—' }}</template>
                    <template #cell-version="{ row }">{{ row.version || '—' }}</template>
                    <template #cell-approved_on="{ row }">{{ shortDate(row.approved_on) || '—' }}</template>
                    <template #cell-responsible_name="{ row }">{{ row.responsible_name || '—' }}</template>
                    <template #cell-status="{ row }">
                        <UiBadge :tone="toneOf(row.status)" :label="row.status_label"></UiBadge>
                    </template>
                    <template #cell-file="{ row }">
                        <UiButton v-if="row.has_file" as="a" target="_blank" size="sm" icon-only :icon="row.is_viewable ? 'eye' : 'download'" :title="row.is_viewable ? 'Ver el archivo' : 'Descargar el archivo'" :href="fileUrl(row)"></UiButton>
                        <span v-else class="text-note text-muted">{{ row.is_file_pending ? 'Por copiar' : 'No tiene' }}</span>
                    </template>
                </UiTable>
            </UiPanel>
            <UiEmpty v-if="!groups.length" title="Nada coincide con la búsqueda."></UiEmpty>
        </div>

        <template #dialogs>
            <QdDocumentDialog v-if="isCreating" mode="create" :processes="processes" :types="types" :policies="policies" :today="today" @written="created" @close="isCreating = false"></QdDocumentDialog>
        </template>
    </DocumentManagement>
</template>
