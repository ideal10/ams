<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiFormGrid, UiFormStatus, UiInput, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { counted, shortDate } from '@/office/formatting/archive';
import * as transfers from '@/routes/office/mipg/document_management/transfers';
import type { ArchiveFileRow, SetupNotice } from '@/office/types/documentManagement';

/** The files of a dependency whose years are over, to choose the ones that are sent. */
defineProps<{ kinds: Record<string, string>; notices: SetupNotice[]; accessNotice: string }>();

const messages = useMessages();
const { busy, get, send } = useArchiveRequest();
const form = reactive({ kind: 'primary', dependency: '', notes: '' });
const dependencies = ref<{ code: number; name: string; files: number }[]>([]);
const files = ref<ArchiveFileRow[]>([]);
/** The numbers of the files to send. */
const chosen = ref<string[]>([]);
const { hasChanges, allowLeaving } = useUnsavedChanges(() => chosen.value);

const COLUMNS = computed<UiColumn[]>(() => [
    { key: 'number', label: 'Expediente', align: 'center', nowrap: true },
    { key: 'subject', label: 'Serie y asunto' },
    { key: 'support_label', label: 'Soporte', align: 'center' },
    { key: 'folios', label: 'Folios', align: 'center' },
    { key: 'closed_on', label: 'Cierre', format: 'date', align: 'center' },
    { key: 'fulfilled_until', label: 'Cumplió', format: 'date', align: 'center' },
    { key: 'disposition_label', label: 'Disposición', align: 'center' },
]);

/** The files with the date their years were over, by the kind of transfer. */
const rows = computed(() => files.value.map((file) => ({ ...file, fulfilled_until: form.kind === 'primary' ? file.management_until : file.central_until })));

async function load() {
    chosen.value = [];
    files.value = [];
    const { kind, dependency } = form;
    const answer = await get<{ dependencies: typeof dependencies.value; files: ArchiveFileRow[] }>(transfers.candidates().url, { kind, dependency });
    if (!answer || kind !== form.kind || dependency !== form.dependency) {
        return;
    }
    dependencies.value = answer.dependencies;
    files.value = answer.files;
    if (!form.dependency && answer.dependencies.length === 1) {
        form.dependency = String(answer.dependencies[0].code);
        load();
    }
}

function changeKind() {
    form.dependency = '';
    load();
}

async function save() {
    if (busy.value) {
        return;
    }
    if (!chosen.value.length) {
        messages.alert('Escoja por lo menos un expediente.');
        return;
    }
    if (await messages.confirm(`¿Enviar ${counted(chosen.value.length, 'expediente')}?`, 'Mientras se reciben no se pueden prestar, mover ni reabrir.')) {
        const answer = await send(transfers.store(), { ...form, files: chosen.value });
        if (answer) {
            await messages.success(answer.message);
            allowLeaving();
            router.visit(transfers.show(String(answer.id)).url);
        }
    }
}

onMounted(load);
</script>

<template>
    <DocumentManagement title="Transferencias" :create-href="transfers.create().url" create-route="office.mipg.document_management.transfers.create" :search-href="transfers.index().url" :back-href="transfers.index().url" enable-submit @submit="save">
        <UiAlert v-for="notice in notices" :key="notice.key" :tone="notice.is_required ? 'warning' : 'info'">
            <span class="flex flex-wrap items-center justify-between gap-gap">
                <span>{{ notice.message }}<template v-if="!notice.url"> Pídaselo al encargado del archivo.</template></span>
                <UiButton v-if="notice.url" :variant="notice.is_required ? 'primary' : 'outline'" size="sm" :href="notice.url" :label="notice.button"></UiButton>
            </span>
        </UiAlert>
        <UiAlert v-if="accessNotice" tone="warning">{{ accessNotice }}</UiAlert>
        <div class="flex flex-wrap items-center justify-between gap-gap">
            <UiAlert tone="info">Salen los expedientes cerrados con su retención cumplida. Entréguelos con la hoja de control o el índice firmado.</UiAlert>
            <UiFormStatus mode="creating" :dirty="hasChanges"></UiFormStatus>
        </div>

        <UiFormGrid :columns="3">
            <UiSelect id="transfer-kind" v-model="form.kind" label="Tipo" required :options="Object.entries(kinds).map(([value, label]) => ({ value, label }))" @update:model-value="changeKind"></UiSelect>
            <UiSelect
                id="transfer-dependency" v-model="form.dependency" label="Dependencia" required :placeholder="dependencies.length ? 'Seleccione' : 'Ninguna tiene expedientes por transferir'"
                :options="dependencies.map((dependency) => ({ value: String(dependency.code), label: `${dependency.name} (${dependency.files})` }))" @update:model-value="load"
            ></UiSelect>
            <UiInput id="transfer-notes" v-model="form.notes" label="Observaciones" maxlength="500"></UiInput>
        </UiFormGrid>

        <h2 class="text-note font-semibold text-copy">Escogidos: {{ chosen.length }} de {{ files.length }}</h2>
        <UiTable
            fill selectable row-key="number" :columns="COLUMNS" :rows="rows" :selected="chosen" :loading="busy && !files.length"
            :empty="form.dependency ? 'No hay expedientes por transferir.' : 'Elija la dependencia.'" @select="chosen = $event as string[]"
        >
            <template #cell-subject="{ row }">{{ row.subject }}<span class="ui-secondary">{{ row.series_code }} {{ row.series_name }}</span></template>
            <template #cell-folios="{ row }">{{ row.folios || '' }}</template>
        </UiTable>
    </DocumentManagement>
</template>
