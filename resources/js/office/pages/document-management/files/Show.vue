<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiDetails, UiDocumentCard, UiFormGrid, UiFormStatus, UiInput, UiModal, UiPanel, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import ArchiveCloseDialog from '@/office/components/document-management/ArchiveCloseDialog.vue';
import ArchiveFileFields from '@/office/components/document-management/ArchiveFileFields.vue';
import ArchiveNewDocuments, { type NewDocument } from '@/office/components/document-management/ArchiveNewDocuments.vue';
import DmPersonDialog from '@/office/components/document-management/DmPersonDialog.vue';
import { useArchiveFileForm } from '@/office/composables/useArchiveFileForm';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { fileSize, shortDate } from '@/office/formatting/archive';
import { FILE_BADGES } from '@/office/formatting/archiveFiles';
import * as files from '@/routes/office/document_management/archive_files';
import { index as loans } from '@/routes/office/document_management/loans';
import type { ArchiveDocumentRow, ArchiveFileDetail, ArchiveFileOptions, Person } from '@/office/types/documentManagement';

/**
 * A file: its number and status stay in view over its documents, its data,
 * which are a form while it is open, and who else reads it. The server
 * checks again who may do what.
 */
const props = defineProps<{ file: ArchiveFileDetail; options: ArchiveFileOptions | null }>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();

const number = props.file.number;
const isOpen = props.file.status === 'open';
const canChange = props.file.can_manage && can('document_management.archive_files.manage');
const isEditable = isOpen && canChange;
const canAdd = isOpen && props.file.can_manage && can('document_management.archive_files.create');
const hasPaper = props.file.support !== 'electronic';

const { form, partyName, chooseParty, missing } = useArchiveFileForm(props.file, props.options?.today ?? '');
const savedForm = JSON.stringify(form.value);
const newDocuments = ref<NewDocument[]>([]);
const { hasChanges, allowLeaving } = useUnsavedChanges(() => [form.value, newDocuments.value.map(({ key }) => key)], () => isEditable || canAdd);

const note = isEditable
    ? 'Los datos se guardan con el botón Guardar; los documentos, con Agregar al expediente.'
    : canAdd ? 'Puede agregar documentos y consultar los que tiene.' : 'Solo puede consultar el expediente.';

const documentTypes = computed(() => props.options?.series.find(({ id }) => id === form.value.series_id)?.document_types ?? []);
/** The places of the archive the file is in now. */
const places = computed(() => props.options?.locations.filter(({ archive }) => archive === (props.file.stage === 'management' ? 'management' : 'central')) ?? []);

const documentData = computed(() => [
    { label: 'Expediente', value: props.file.number },
    { label: 'Etapa', value: props.file.stage_label },
    ...(props.file.access_level !== 'public' ? [{ label: 'Acceso', value: props.file.access_label }] : []),
    { label: 'Apertura', value: shortDate(props.file.opened_on) },
    { label: 'Cierre', value: shortDate(props.file.closed_on) },
    { label: 'Fechas extremas', value: props.file.first_date ? `${shortDate(props.file.first_date)} a ${shortDate(props.file.last_date)}` : '' },
    { label: 'Folios', value: String(props.file.folios) },
    ...(props.file.lent_to ? [{ label: 'Prestado a', value: props.file.lent_to }] : []),
]);

const DOCUMENT_COLUMNS = computed<UiColumn[]>(() => [
    { key: 'position', label: 'N°', align: 'center', fit: true },
    { key: 'name', label: 'Documento', secondary: 'type' },
    { key: 'date', label: 'Fecha', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'folio_range', label: 'Folios', align: 'center', nowrap: true, fit: true },
    { key: 'archive', label: 'Archivo' },
    { key: 'registered_by', label: 'Agregado por', secondary: 'registered_at' },
    { key: 'view', label: '', fit: true },
    ...(isEditable ? [{ key: 'withdraw', label: '', fit: true }] : []),
]);

const documentRows = computed(() => props.file.documents.map((document) => ({
    ...document,
    archive: document.support === 'physical' ? 'En papel' : document.original_name,
})));

const detailItems = computed(() => [
    { label: 'Serie', value: `${props.file.series_code} ${props.file.series_name}`, wide: true },
    { label: 'Asunto', value: props.file.subject, wide: true },
    { label: 'Dependencia', value: props.file.dependency_name },
    { label: 'Tercero', value: props.file.party_name },
    { label: 'Soporte', value: props.file.support_label },
    { label: 'Acceso', value: props.file.access_label },
    { label: 'Ubicación', value: props.file.location || 'Sin ubicar' },
    { label: 'Carpeta', value: props.file.folder },
    { label: 'Abierto por', value: props.file.created_by },
    ...(!isOpen ? [
        { label: 'En gestión hasta', value: shortDate(props.file.management_until) },
        { label: 'En central hasta', value: shortDate(props.file.central_until) },
        { label: 'Disposición final', value: props.file.disposition_label },
    ] : []),
    ...(props.file.notes ? [{ label: 'Observaciones', value: props.file.notes, wide: true }] : []),
]);

const locationOptions = computed(() => [
    { value: '', label: 'Sin ubicar' },
    ...(isInactivePlace.value ? [{ value: place.value.location_id, label: `${props.file.location} (inactiva)` }] : []),
    ...places.value.map((option) => ({ value: option.id, label: option.path })),
]);
const isLocating = computed({
    get: () => openWindow.value === 'locate',
    set: (value: boolean) => {
        if (!value) {
            openWindow.value = null;
        }
    },
});

const openWindow = ref<'party' | 'employee' | 'close' | 'locate' | null>(null);
const place = ref({ location_id: props.file.location_id ?? '', folder: props.file.folder });
const isInactivePlace = computed(() => place.value.location_id !== '' && !places.value.some(({ id }) => id === place.value.location_id));

/** The page is read again: what was done changes what can be done. */
async function finish(answer: Written | null) {
    if (answer) {
        openWindow.value = null;
        await messages.success(answer.message);
        allowLeaving();
        router.visit(files.show(number).url, { preserveScroll: true });
    }
}

/** The actions read the page again, so they wait for the changes. */
function canAct(): boolean {
    if (hasChanges.value) {
        messages.alert('Hay cambios o documentos sin guardar. Guárdelos primero.');
    }

    return !busy.value && !hasChanges.value;
}

async function save() {
    if (busy.value || !isEditable) {
        return;
    }
    if (missing()) {
        messages.alert(missing());
        return;
    }
    if (newDocuments.value.length) {
        messages.alert('Hay documentos sin agregar. Pulse Agregar al expediente o quítelos.');
        return;
    }
    if (await messages.confirm('¿Está seguro de guardar el expediente?')) {
        finish(await send(files.update(number), { ...form.value, revision: props.file.revision }));
    }
}

async function addDocuments() {
    if (JSON.stringify(form.value) !== savedForm) {
        messages.alert('Hay cambios en los datos sin guardar. Guárdelos primero.');
        return;
    }
    finish(await send(files.add_documents(number), {
        documents: newDocuments.value.map(({ type, name, date, folios, upload }) => ({ type, name, date, is_paper: upload === null, ...(upload ? { upload } : { folios }) })),
    }));
}

async function withdraw(document: ArchiveDocumentRow) {
    const reason = canAct() && await messages.ask(`¿Retirar «${document.name}»?`, 'Motivo. El documento queda en la lista como retirado', { button: 'Retirar' });
    if (reason) {
        finish(await send(files.withdraw([number, document.id]), { reason }));
    }
}

function openClosing() {
    if (!canAct()) {
        return;
    }
    if (!props.file.documents_count) {
        messages.alert('El expediente no tiene documentos.');
        return;
    }
    openWindow.value = 'close';
}

async function close(data: { series_id: string; date: string }) {
    if (await messages.confirm('¿Cerrar el expediente?', 'Ya no recibirá documentos.')) {
        finish(await send(files.close(number), data));
    }
}

async function reopen() {
    const reason = canAct() && await messages.ask('¿Reabrir el expediente?', 'Motivo. La retención volverá a contar desde el nuevo cierre', { button: 'Reabrir' });
    if (reason) {
        finish(await send(files.reopen(number), { reason }));
    }
}

async function locate() {
    finish(await send(files.locate(number), place.value));
}

function pickParty(person: Person | null) {
    chooseParty(person);
    openWindow.value = null;
}

async function grant(person: Person | null) {
    openWindow.value = null;
    if (person && (await messages.confirm(`¿Dar acceso a ${person.name}?`, 'Podrá leer los documentos, no cambiarlos.'))) {
        finish(await send(files.grant(number), { identification_number: person.identification_number }));
    }
}

async function revoke(person: Person) {
    if (canAct() && (await messages.confirm(`¿Quitar el acceso a ${person.name}?`))) {
        finish(await send(files.revoke(number), { identification_number: person.identification_number }));
    }
}
</script>

<template>
    <DocumentManagement title="Expedientes" :create-href="files.create().url" create-route="office.document_management.archive_files.create" :search-href="files.index().url" :back-href="files.index().url" :enable-submit="isEditable" @submit="save">
        <div class="flex items-center justify-between gap-gap">
            <p class="text-note text-muted">{{ note }}</p>
            <UiFormStatus v-if="isEditable || canAdd" mode="editing" :dirty="hasChanges"></UiFormStatus>
        </div>

        <UiDocumentCard :status="{ label: file.status_label, tone: FILE_BADGES[file.status] }" :data="documentData"></UiDocumentCard>
        <div class="flex flex-wrap items-center gap-2">
            <UiButton v-if="canChange && file.status === 'closed' && file.stage === 'management'" icon="undo" label="Reabrir" :disabled="busy" @click="reopen"></UiButton>
            <UiButton v-if="hasPaper && file.status !== 'eliminated' && can('document_management.archive_loans.create')" icon="arrow-right" label="Prestar" :href="loans({ query: { file: number } }).url"></UiButton>
            <UiButton v-if="hasPaper" as="a" icon="list" label="Hoja de control" :href="files.control_sheet(number).url" target="_blank" rel="noopener"></UiButton>
            <UiButton v-if="file.support !== 'physical'" as="a" icon="list" label="Índice electrónico" :href="files.document_index(number).url" target="_blank" rel="noopener"></UiButton>
            <UiButton v-if="hasPaper" as="a" icon="badge" label="Rótulo" :href="files.label(number).url" target="_blank" rel="noopener"></UiButton>
            <UiButton v-if="isEditable" variant="primary" icon="lock" label="Cerrar expediente" :disabled="busy" @click="openClosing"></UiButton>
        </div>

        <UiPanel title="Documentos" :count="file.documents_count" flush>
            <UiAlert v-if="!file.can_read && file.status !== 'eliminated'" tone="warning">Es un expediente reservado: los documentos solo los abre quien tiene acceso.</UiAlert>
            <UiTable v-if="file.documents.length" :columns="DOCUMENT_COLUMNS" :rows="documentRows">
                <template #cell-name="{ row }">
                    {{ row.name }}<span class="ui-secondary">{{ row.type }}</span>
                    <span v-if="row.withdrawn_reason" class="block text-danger">Retirado: {{ row.withdrawn_reason }}</span>
                </template>
                <template #cell-archive="{ row }">
                    {{ row.archive }}<span v-if="row.size" class="ui-secondary" :title="`SHA-256: ${row.sha256}`">{{ fileSize(row.size) }}</span>
                </template>
                <template #cell-view="{ row }">
                    <div v-if="row.support !== 'physical' && file.can_read" class="flex gap-1">
                        <UiButton v-if="row.is_viewable" as="a" size="sm" icon="eye" label="Ver" :href="files.document([number, row.id]).url" target="_blank" rel="noopener"></UiButton>
                        <UiButton as="a" size="sm" icon="download" label="Descargar" :href="files.document([number, row.id], { query: { download: 1 } }).url" target="_blank" rel="noopener"></UiButton>
                    </div>
                </template>
                <template #cell-withdraw="{ row }">
                    <UiButton v-if="!row.withdrawn_reason" variant="danger-outline" size="sm" icon="close" icon-only title="Retirar el documento" @click="withdraw(row)"></UiButton>
                </template>
            </UiTable>
            <UiAlert v-else tone="info">Todavía no hay documentos</UiAlert>
        </UiPanel>

        <ArchiveNewDocuments v-if="canAdd && options" v-model="newDocuments" :types="documentTypes" :today="options.today" :max-uploads="options.max_uploads" :busy="busy" @save="addDocuments"></ArchiveNewDocuments>

        <ArchiveFileFields v-if="isEditable && options" v-model="form" :options="options" :file="file" :party-name="partyName" @pick-party="openWindow = 'party'"></ArchiveFileFields>
        <UiPanel v-else title="Datos del expediente">
            <template v-if="canChange && hasPaper && file.status !== 'eliminated'" #actions>
                <UiButton size="sm" icon="box" label="Cambiar ubicación" @click="openWindow = 'locate'"></UiButton>
            </template>
            <UiDetails :items="detailItems"></UiDetails>
        </UiPanel>

        <UiPanel v-if="canChange" title="Acceso de otros funcionarios">
            <template #actions>
                <UiButton size="sm" label="Dar acceso" @click="canAct() && (openWindow = 'employee')"></UiButton>
            </template>
            <ul v-if="file.grants.length" class="flex flex-col divide-y divide-line">
                <li v-for="person in file.grants" :key="person.identification_number" class="flex items-center justify-between gap-gap py-1">
                    <div class="flex flex-col">
                        <strong>{{ person.name }}</strong>
                        <span class="text-caption text-muted">{{ person.identification_number }} · Lo dio {{ person.granted_by }} el {{ person.granted_at }}</span>
                    </div>
                    <UiButton variant="danger-outline" size="sm" icon="close" icon-only title="Quitar el acceso" @click="revoke(person)"></UiButton>
                </li>
            </ul>
            <p v-else class="text-note text-muted">{{ file.access_level === 'reserved' ? 'Solo lo lee quien lo abrió.' : 'Lo leen los funcionarios de la dependencia y el encargado del archivo.' }}</p>
        </UiPanel>

        <DmPersonDialog v-if="openWindow === 'party'" title="Buscar tercero" source="parties" :clear-label="form.party_identification ? 'Dejar sin tercero' : undefined" @choose="pickParty" @close="openWindow = null"></DmPersonDialog>
        <DmPersonDialog v-if="openWindow === 'employee'" title="Dar acceso a un funcionario" source="employees" @choose="grant" @close="openWindow = null"></DmPersonDialog>
        <ArchiveCloseDialog v-if="openWindow === 'close' && options" :file="file" :today="options.today" :sending="busy" @confirm="close" @close="openWindow = null"></ArchiveCloseDialog>
        <UiModal v-model="isLocating" size="lg" title="Cambiar ubicación">
            <UiFormGrid :columns="3">
                <UiSelect id="locate-place" v-model="place.location_id" class="ui-span-2" label="Ubicación" :options="locationOptions"></UiSelect>
                <UiInput id="locate-folder" v-model="place.folder" label="Carpeta" maxlength="20"></UiInput>
            </UiFormGrid>
            <template #footer>
                <UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="locate"></UiButton>
            </template>
        </UiModal>
    </DocumentManagement>
</template>
