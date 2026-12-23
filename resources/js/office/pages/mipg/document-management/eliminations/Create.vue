<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiFormStatus, UiInput, UiTable, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import ArchiveSetupNotices from '@/office/components/document-management/ArchiveSetupNotices.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { counted, shortDate } from '@/office/formatting/archive';
import * as eliminations from '@/routes/office/mipg/document_management/eliminations';
import type { ArchiveFileRow, SetupNotice } from '@/office/types/documentManagement';

/** The files whose retention is over, to choose the ones proposed to be eliminated. */
const props = defineProps<{ files: (ArchiveFileRow & { registry_number: string })[]; isKeeper: boolean; notices: SetupNotice[] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const reason = ref('');
/** The numbers of the files to eliminate. */
const chosen = ref<string[]>([]);
const { hasChanges, allowLeaving } = useUnsavedChanges(() => [chosen.value, reason.value]);

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Expediente', align: 'center', nowrap: true, fit: true },
    { key: 'subject', label: 'Serie y asunto', secondary: 'series_text' },
    { key: 'dependency_name', label: 'Dependencia' },
    { key: 'support_label', label: 'Soporte', align: 'center', fit: true },
    { key: 'folios', label: 'Folios', align: 'center', fit: true, format: (value: number) => (value ? String(value) : '') },
    { key: 'central_until', label: 'Cumplió', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'disposition_label', label: 'Disposición', align: 'center', fit: true },
    { key: 'registry_number', label: 'RUSD', align: 'center', fit: true, format: (value: string) => value || 'Sin registro' },
];

const allowed = computed(() => props.files.filter((file) => file.registry_number));
const hasNoRegistry = (row: { registry_number: string }) => !row.registry_number;
const rows = computed(() => props.files.map((file) => ({ ...file, series_text: `${file.series_code} ${file.series_name}` })));

async function save() {
    if (busy.value) {
        return;
    }
    if (!chosen.value.length || !reason.value.trim()) {
        messages.alert('Escriba el motivo y escoja por lo menos un expediente.');
        return;
    }
    if (await messages.confirm(`¿Proponer la eliminación de ${counted(chosen.value.length, 'expediente')}?`, 'No se borra nada hasta que el Comité la apruebe y se ejecute.')) {
        const answer = await send(eliminations.store(), { reason: reason.value, files: chosen.value });
        if (answer) {
            await messages.success(answer.message);
            allowLeaving();
            router.visit(eliminations.show(String(answer.id)).url);
        }
    }
}
</script>

<template>
    <DocumentManagement title="Disposición final" :create-href="isKeeper ? eliminations.create().url : undefined" create-route="office.mipg.document_management.eliminations.create" :search-href="eliminations.index().url" :back-href="eliminations.index().url" :enable-submit="isKeeper" @submit="save">
        <ArchiveSetupNotices :notices="notices"></ArchiveSetupNotices>
        <div class="flex items-center justify-between gap-gap">
            <p class="text-note text-muted">{{ isKeeper ? 'Se eliminan expedientes completos. De las series de selección, deje sin escoger la muestra que se conserva.' : 'Solo el encargado del archivo propone eliminaciones.' }}</p>
            <UiFormStatus v-if="isKeeper" mode="creating" :dirty="hasChanges"></UiFormStatus>
        </div>
        <UiInput id="elimination-reason" v-model="reason" class="max-w-2xl" label="Motivo" required maxlength="500"></UiInput>

        <div class="ui-page">
            <div class="ui-page__results">
                <h2 class="ui-page__title">Escogidos: {{ chosen.length }} de {{ allowed.length }}</h2>
            </div>
            <UiAlert v-if="files.length > allowed.length" tone="warning">{{ counted(files.length - allowed.length, 'expediente') }} de una tabla de retención sin registro en el RUSD. Escríbalo en Tablas de retención para poder eliminarlos.</UiAlert>
            <UiTable
                fill selectable row-key="number" :columns="COLUMNS" :rows="rows" :row-disabled="hasNoRegistry"
                empty="No hay expedientes con la retención cumplida por eliminar." @select="chosen = $event as string[]"
            ></UiTable>
        </div>
    </DocumentManagement>
</template>
