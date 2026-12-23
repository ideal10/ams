<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { openUrl } from '@/shared/embed/bridge';
import { UiAlert, UiBadge, UiButton, UiCheckbox, UiDetails, UiFilters, UiFormStatus, UiInput, UiPanel, UiSelect, UiTable, type UiColumn, type UiTone } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { shortDate } from '@/office/formatting/archive';
import { show as showFile } from '@/routes/office/document_management/archive_files';
import * as transfers from '@/routes/office/document_management/transfers';
import type { ArchiveTransferDetail, PlaceOption, TransferStatus, TransferredFile } from '@/office/types/documentManagement';

/** The files that were sent. While they wait, the keeper of the archive accepts or returns each one. */
const props = defineProps<{ transfer: ArchiveTransferDetail; canReceive: boolean; canAnnul: boolean; locations: PlaceOption[] }>();

const TONES: Record<TransferStatus, UiTone> = { sent: 'warning', received: 'success', annulled: 'danger' };

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const number = props.transfer.number;
const canManage = can('document_management.archive_transfers.manage');
const receives = props.canReceive && canManage;
const canOpenFiles = can('document_management.archive_files.view');

/** What is answered about each file, by its number. */
const answers = ref(Object.fromEntries(props.transfer.files.map((file) => [file.number, { is_accepted: true, reason: '', location_id: '', folder: file.folder }])));
const place = ref('');
const note = ref('');
const { hasChanges, allowLeaving } = useUnsavedChanges(() => [answers.value, note.value], () => receives);

function placeAll() {
    Object.values(answers.value).forEach((answer) => { answer.location_id = place.value; });
}

/** In another tab, so the answers are not lost. */
function openFile(file: TransferredFile) {
    if (canOpenFiles) {
        openUrl(showFile(file.number).url, '_blank');
    }
}

async function finish(answer: Written | null) {
    if (answer) {
        await messages.success(answer.message);
        allowLeaving();
        router.visit(transfers.show(number).url);
    }
}

async function receive() {
    const rows = Object.entries(answers.value).map(([file, answer]) => ({ file, ...answer }));
    if (rows.some((row) => !row.is_accepted && !row.reason.trim())) {
        messages.alert('Escriba el motivo de cada expediente que devuelve.');
        return;
    }
    if (await messages.confirm(`¿Recibir ${rows.filter((row) => row.is_accepted).length} de ${rows.length} expedientes?`, 'No se puede deshacer.')) {
        finish(await send(transfers.receive(number), { note: note.value, answers: rows }));
    }
}

async function annul() {
    const reason = await messages.ask('¿Anular la transferencia?', 'Motivo. Los expedientes quedan donde estaban', { button: 'Anular' });
    if (reason) {
        finish(await send(transfers.annul(number), { reason }));
    }
}

const columns = computed<UiColumn[]>(() => [
    { key: 'number', label: 'Expediente', align: 'center', nowrap: true },
    { key: 'subject', label: 'Serie y asunto' },
    { key: 'support_label', label: 'Soporte', align: 'center' },
    { key: 'folios', label: 'Folios', align: 'center' },
    { key: 'first_date', label: 'Fechas extremas', align: 'center', nowrap: true },
    { key: 'is_accepted', label: receives ? 'Se acepta' : 'Resultado', align: 'center' },
    { key: 'reason', label: 'Ubicación o motivo' },
    ...(receives ? [{ key: 'folder', label: 'Carpeta', width: '8%' }] : []),
]);

const details = computed(() => [
    { label: 'Dependencia', value: props.transfer.dependency_name },
    { label: 'Enviada', value: `${props.transfer.sent_at} · ${props.transfer.sent_by}` },
    ...(props.transfer.finished_at ? [{ label: props.transfer.status_label, value: `${props.transfer.finished_at} · ${props.transfer.finished_by}` }] : []),
]);

const locationOptions = computed(() => props.locations.map((location) => ({ value: location.id, label: location.path })));

const result = (file: TransferredFile) => (file.is_accepted === null ? 'Pendiente' : file.is_accepted ? 'Aceptado' : 'Devuelto');
</script>

<template>
    <DocumentManagement title="Transferencias" :create-href="transfers.create().url" create-route="office.document_management.transfers.create" :search-href="transfers.index().url" :back-href="transfers.index().url">
        <div class="flex flex-wrap items-center justify-between gap-gap">
            <UiAlert tone="info">{{ receives ? 'Revise cada expediente contra el inventario y pulse Recibir. Los devueltos vuelven a su archivo.' : 'El acta y el inventario se imprimen con los botones de esta pantalla.' }}</UiAlert>
            <UiFormStatus v-if="receives" mode="editing" :dirty="hasChanges"></UiFormStatus>
        </div>
        <UiPanel>
            <div class="flex flex-wrap items-center justify-between gap-gap">
                <div class="flex flex-wrap items-center gap-gap">
                    <strong>{{ transfer.number }}</strong>
                    <UiBadge :tone="TONES[transfer.status]" :label="transfer.status_label"></UiBadge>
                    <span class="text-muted">{{ transfer.kind_label }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-gap">
                    <UiButton v-if="canAnnul && canManage" variant="danger-outline" icon="ban" label="Anular" :disabled="busy" @click="annul"></UiButton>
                    <template v-if="transfer.status !== 'annulled'">
                        <UiButton icon="print" label="Acta" as="a" target="_blank" :href="transfers.record(number).url"></UiButton>
                        <UiButton icon="list" label="Inventario" as="a" target="_blank" :href="transfers.inventory(number).url"></UiButton>
                    </template>
                    <UiButton v-if="receives" variant="primary" icon="check" label="Recibir" :disabled="busy" @click="receive"></UiButton>
                </div>
            </div>
            <UiDetails :items="details"></UiDetails>
        </UiPanel>
        <UiAlert v-if="transfer.notes" tone="info">{{ transfer.notes }}</UiAlert>
        <UiAlert v-if="transfer.finishing_note" tone="info">{{ transfer.finishing_note }}</UiAlert>
        <UiAlert v-if="transfer.hidden" tone="warning">Hay {{ transfer.hidden }} expedientes reservados que no puede ver. El acta y el inventario completos los imprime el encargado del archivo.</UiAlert>
        <UiFilters v-if="receives" :buttons="false">
            <UiSelect id="transfer-place" v-model="place" label="Poner todos los aceptados en" class="ui-span-2" placeholder="Sin ubicar" :options="locationOptions" @update:model-value="placeAll"></UiSelect>
            <UiInput id="transfer-note" v-model="note" label="Nota del recibo" class="ui-span-2" maxlength="500"></UiInput>
        </UiFilters>
        <UiTable fill :openable="canOpenFiles" open-text="Doble clic para abrir el expediente" row-key="number" :columns="columns" :rows="transfer.files" @open="openFile">
            <template #cell-subject="{ row }">{{ row.subject }}<span class="ui-secondary">{{ row.series_code }} {{ row.series_name }}</span></template>
            <template #cell-support_label="{ row }">{{ row.support_label }}<span v-if="row.electronic_count" class="ui-secondary">{{ row.electronic_count }} electrónicos</span></template>
            <template #cell-folios="{ row }">{{ row.folios || '' }}</template>
            <template #cell-first_date="{ row }">{{ shortDate(row.first_date) }}<br>{{ shortDate(row.last_date) }}</template>
            <template #cell-is_accepted="{ row }">
                <UiCheckbox v-if="receives" v-model="answers[row.number].is_accepted" :aria-label="`Aceptar ${row.number}`"></UiCheckbox>
                <template v-else>{{ result(row) }}</template>
            </template>
            <template #cell-reason="{ row }">
                <template v-if="receives">
                    <UiInput v-if="!answers[row.number].is_accepted" v-model="answers[row.number].reason" maxlength="300" placeholder="Por qué se devuelve" :aria-label="`Motivo ${row.number}`"></UiInput>
                    <UiSelect v-else-if="row.support !== 'electronic'" v-model="answers[row.number].location_id" placeholder="Sin ubicar" :options="locationOptions" :aria-label="`Ubicación ${row.number}`"></UiSelect>
                </template>
                <template v-else>{{ row.is_accepted === false ? row.reason : row.location }}<span v-if="row.is_accepted !== false && row.folder" class="ui-secondary">Carpeta {{ row.folder }}</span></template>
            </template>
            <template #cell-folder="{ row }"><UiInput v-if="answers[row.number].is_accepted && row.support !== 'electronic'" v-model="answers[row.number].folder" maxlength="20" :aria-label="`Carpeta ${row.number}`"></UiInput></template>
        </UiTable>
    </DocumentManagement>
</template>
