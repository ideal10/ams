<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton, UiInput, UiModal, UiTable, UiSearchPage, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import ArchiveSetupNotices from '@/office/components/document-management/ArchiveSetupNotices.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { usePermissions } from '@/office/composables/usePermissions';
import { plain, shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/document_management';
import { show } from '@/routes/office/document_management/archive_files';
import { files as filesIn, label } from '@/routes/office/document_management/central_archive';
import type { ArchiveFileRow, SetupNotice } from '@/office/types/documentManagement';

interface OccupiedPlace {
    id: string;
    number: number;
    archive_label: string;
    kind_label: string;
    path: string;
    files: number;
    first_date: string;
    last_date: string;
}

/** What is in each place, with its label, and the window with the files of one. */
const props = defineProps<{ places: OccupiedPlace[]; withoutPlace: number; notices: SetupNotice[] }>();

const { can } = usePermissions();
const { get } = useArchiveRequest();
const search = ref('');
const opened = ref<OccupiedPlace | null>(null);
const files = ref<ArchiveFileRow[]>([]);
const canOpenFiles = can('document_management.archive_files.view');

const shown = computed(() => props.places.filter((place) => plain(`${place.archive_label} ${place.path}`).includes(plain(search.value))));

const PLACE_COLUMNS: UiColumn[] = [
    { key: 'archive_label', label: 'Archivo' },
    { key: 'kind_label', label: 'Tipo' },
    { key: 'path', label: 'Ubicación' },
    { key: 'files', label: 'Expedientes', align: 'center', fit: true },
    { key: 'first_date', label: 'Desde', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'last_date', label: 'Hasta', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'label', label: 'Rótulo', align: 'center', fit: true },
];

const FILE_COLUMNS: UiColumn[] = [
    { key: 'folder', label: 'Carpeta', align: 'center', fit: true },
    { key: 'number', label: 'Expediente', align: 'center', nowrap: true, fit: true },
    { key: 'subject', label: 'Asunto', secondary: 'series_text' },
    { key: 'folios', label: 'Folios', align: 'center', fit: true },
];

const isOpen = computed({
    get: () => opened.value !== null,
    set: (value: boolean) => {
        if (!value) {
            opened.value = null;
        }
    },
});
const fileRows = computed(() => files.value.map((file) => ({ ...file, series_text: `${file.series_code} ${file.series_name}` })));

async function open(place: OccupiedPlace) {
    opened.value = place;
    files.value = [];
    const answer = await get<{ files: ArchiveFileRow[] }>(filesIn(place.number).url);
    if (!answer) {
        opened.value = null;
        return;
    }
    files.value = answer.files;
}

function openFile(file: ArchiveFileRow) {
    if (canOpenFiles) {
        router.visit(show(file.number).url);
    }
}
</script>

<template>
    <DocumentManagement title="Archivo Central" :back-href="moduleIndex().url">
        <UiSearchPage
            :results-title="`Ubicaciones con expedientes: ${shown.length}`" :columns="PLACE_COLUMNS" :rows="shown" empty="No hay expedientes ubicados."
            @clear="search = ''" @open="open"
        >
            <template #note>
                <ArchiveSetupNotices :notices="notices"></ArchiveSetupNotices>
                <p class="text-note text-muted">Abra una ubicación con doble clic para ver sus expedientes.<template v-if="withoutPlace"> Hay {{ withoutPlace }} con papel sin ubicar.</template></p>
            </template>
            <template #filters>
                <UiInput id="place-search" v-model="search" class="ui-span-2" type="search" label="Buscar" placeholder="Depósito, estante o caja"></UiInput>
            </template>
            <template #cell-label="{ row }">
                <UiButton variant="link" size="sm" as="a" :href="label(row.number).url" target="_blank" rel="noopener" label="Imprimir" @dblclick.stop></UiButton>
            </template>
        </UiSearchPage>

        <UiModal v-model="isOpen" size="lg" :title="opened?.path ?? ''">
            <UiTable :columns="FILE_COLUMNS" :rows="fileRows" :openable="canOpenFiles" empty="Cargando…" @open="openFile"></UiTable>
        </UiModal>
    </DocumentManagement>
</template>
