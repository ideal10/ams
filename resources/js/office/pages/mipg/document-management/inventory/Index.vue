<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiDateInput, UiInput, UiSearchPage, UiSelect, type UiColumn } from '@ideal10/stylebook';
import { downloadFile } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import ArchiveSetupNotices from '@/office/components/document-management/ArchiveSetupNotices.vue';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { shortDate } from '@/office/formatting/archive';
import { FILE_BADGES } from '@/office/formatting/archiveFiles';
import { index as moduleIndex } from '@/routes/office/mipg';
import { show } from '@/routes/office/mipg/document_management/archive_files';
import { excel, index, pdf } from '@/routes/office/mipg/document_management/inventory';
import type { ArchiveFileRow, Dependency, Paged, SetupNotice } from '@/office/types/documentManagement';

/** The files by office and series, with their retention, and the ones that wait for a transfer or their final disposition. */
const props = defineProps<{
    files: Paged<ArchiveFileRow>;
    filters: Record<string, string>;
    options: { dependencies: Dependency[]; statuses: Record<string, string>; stages: Record<string, string>; supports: Record<string, string>; alerts: Record<string, string> };
    alerts: Record<string, number>;
    /** The files a PDF takes; the Excel takes them all. */
    printLimit: number;
    overdueLoans: number;
    notices: SetupNotice[];
}>();

const { can } = usePermissions();
const messages = useMessages();
const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Expediente', align: 'center', nowrap: true, fit: true },
    { key: 'subject', label: 'Serie y asunto', secondary: 'series_text' },
    { key: 'dependency_name', label: 'Dependencia' },
    { key: 'extreme_dates', label: 'Fechas extremas', align: 'center', nowrap: true, fit: true },
    { key: 'location', label: 'Ubicación', secondary: 'folder_text' },
    { key: 'folios', label: 'Folios', align: 'center', fit: true, format: (value: number) => (value ? String(value) : '') },
    { key: 'support_label', label: 'Soporte', align: 'center', fit: true },
    { key: 'kept_until', label: 'Conservar hasta', align: 'center', nowrap: true, fit: true },
    { key: 'disposition_label', label: 'Disposición', align: 'center', fit: true },
    { key: 'status', label: 'Estado', align: 'center', fit: true },
];

const toOptions = (all: string, options: Record<string, string>) => [{ value: '', label: all }, ...Object.entries(options).map(([value, label]) => ({ value, label }))];
const dependencyOptions = computed(() => [{ value: '', label: 'Todas' }, ...props.options.dependencies.map(({ code, name }) => ({ value: String(code), label: name }))]);
const alertOptions = computed(() => [{ value: '', label: 'Todos' }, ...Object.entries(props.options.alerts).map(([value, label]) => ({ value, label: `${label} (${props.alerts[value]})` }))]);

const form = reactive({ ...props.filters });
const canOpenFiles = can('mipg.archive_files.view');

/** "Por transferir al archivo central: 3. " of each alert with files. */
const alertText = computed(() => Object.entries(props.options.alerts).filter(([key]) => props.alerts[key]).map(([key, name]) => `${name}: ${props.alerts[key]}. `).join(''));

const chosen = (filters: Record<string, string>) => Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));

function search(page = 1) {
    router.get(index().url, chosen({ ...form, page: page > 1 ? String(page) : '' }), { preserveState: true, replace: true });
}

function open(file: ArchiveFileRow) {
    if (canOpenFiles) {
        router.visit(show(file.number).url);
    }
}

/** The end of the years in its current stage. */
function keptUntil(file: ArchiveFileRow): string {
    return file.stage === 'historical' ? 'Permanente' : shortDate(file.stage === 'management' ? file.management_until : file.central_until);
}

function clear() {
    Object.keys(form).forEach((key) => (form[key] = ''));
    search();
}

const rows = computed(() => props.files.rows.map((file) => ({
    ...file,
    series_text: `${file.series_code} ${file.series_name}`,
    extreme_dates: file.first_date ? `${shortDate(file.first_date)} a ${shortDate(file.last_date)}` : '',
    folder_text: file.folder ? `Carpeta ${file.folder}` : '',
    kept_until: keptUntil(file),
})));

/** With the filters of the list that is shown. */
function print(route: typeof pdf | typeof excel) {
    if (!props.files.total) {
        messages.alert('No hay expedientes para exportar.');
        return;
    }
    if (route === pdf && props.files.total > props.printLimit) {
        messages.alert(`Un PDF lleva hasta ${props.printLimit} expedientes. Use los filtros o el Excel.`);
        return;
    }
    const url = route({ query: chosen(props.filters) }).url;

    if (route === excel) {
        downloadFile(url, messages.alert);
    } else {
        window.open(url, '_blank', 'noopener');
    }
}
</script>

<template>
    <DocumentManagement title="Inventario Documental" :back-href="moduleIndex().url" enable-pdf-export enable-excel-export @pdf-export="print(pdf)" @excel-export="print(excel)">
        <UiSearchPage
            :results-title="`Resultados: ${files.total}`" :columns="COLUMNS" :rows="rows" empty="No hay resultados de su búsqueda." :page="files.page" :pages="files.pages" :openable="canOpenFiles"
            @search="search()" @clear="clear" @open="open" @page="search"
        >
            <template #note>
                <ArchiveSetupNotices :notices="notices"></ArchiveSetupNotices>
                <UiAlert v-if="alertText" tone="warning">{{ alertText }}Fíltrelos en Retención cumplida.</UiAlert>
                <UiAlert v-if="overdueLoans" tone="warning">Préstamos vencidos sin devolver: {{ overdueLoans }}. Véalos en Préstamos.</UiAlert>
                <p class="text-note text-muted">El PDF y el Excel llevan todos los expedientes de los filtros, no solo esta página.<template v-if="canOpenFiles"> Abra uno con doble clic.</template></p>
            </template>
            <template #filters>
                <UiInput id="inventory-search" v-model="form.search" class="ui-span-2" type="search" label="Buscar" placeholder="N°, asunto, serie o tercero"></UiInput>
                <UiSelect id="inventory-dependency" v-model="form.dependency" class="ui-span-2" label="Dependencia" :options="dependencyOptions" @change="search()"></UiSelect>
                <UiSelect id="inventory-status" v-model="form.status" label="Estado" :options="toOptions('Todos', options.statuses)" @change="search()"></UiSelect>
                <UiSelect id="inventory-stage" v-model="form.stage" label="Etapa" :options="toOptions('Todas', options.stages)" @change="search()"></UiSelect>
                <UiSelect id="inventory-support" v-model="form.support" label="Soporte" :options="toOptions('Todos', options.supports)" @change="search()"></UiSelect>
                <UiSelect id="inventory-alert" v-model="form.alert" class="ui-span-2" label="Retención cumplida" :options="alertOptions" @change="search()"></UiSelect>
                <UiDateInput id="inventory-from" v-model="form.from" label="Abierto desde"></UiDateInput>
                <UiDateInput id="inventory-to" v-model="form.to" label="Hasta"></UiDateInput>
            </template>
            <template #cell-status="{ row }">
                <UiBadge :tone="FILE_BADGES[row.status as keyof typeof FILE_BADGES]" :label="row.status_label"></UiBadge>
                <span v-if="row.stage !== 'management'" class="ui-secondary">{{ row.stage_label }}</span>
            </template>
        </UiSearchPage>
    </DocumentManagement>
</template>
