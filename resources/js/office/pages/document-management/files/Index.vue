<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiDateInput, UiInput, UiSearchPage, UiSelect, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import ArchiveSetupNotices from '@/office/components/document-management/ArchiveSetupNotices.vue';
import { shortDate } from '@/office/formatting/archive';
import { FILE_BADGES } from '@/office/formatting/archiveFiles';
import { index as moduleIndex } from '@/routes/office/document_management';
import { create, index, show } from '@/routes/office/document_management/archive_files';
import type { ArchiveFileRow, Dependency, Paged, SetupNotice } from '@/office/types/documentManagement';

/** The files the person may see, by page. */
const props = defineProps<{
    files: Paged<ArchiveFileRow>;
    filters: Record<string, string>;
    options: { dependencies: Dependency[]; statuses: Record<string, string>; stages: Record<string, string> };
    notices: SetupNotice[];
    accessNotice: string;
}>();

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Expediente', align: 'center', nowrap: true, fit: true },
    { key: 'subject', label: 'Asunto', secondary: 'party_name' },
    { key: 'series_code', label: 'Serie', secondary: 'series_name' },
    { key: 'dependency_name', label: 'Dependencia' },
    { key: 'location', label: 'Ubicación', secondary: 'folder_text' },
    { key: 'support_label', label: 'Soporte', align: 'center', fit: true },
    { key: 'documents_count', label: 'Documentos', align: 'center', fit: true },
    { key: 'opened_on', label: 'Apertura', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'closed_on', label: 'Cierre', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'status', label: 'Estado', align: 'center', fit: true },
];

const toOptions = (all: string, options: Record<string, string>) => [{ value: '', label: all }, ...Object.entries(options).map(([value, label]) => ({ value, label }))];
const dependencyOptions = computed(() => [{ value: '', label: 'Todas' }, ...props.options.dependencies.map(({ code, name }) => ({ value: String(code), label: name }))]);
const rows = computed(() => props.files.rows.map((file) => ({ ...file, folder_text: file.folder ? `Carpeta ${file.folder}` : '' })));

const form = reactive({ ...props.filters });

function search(page = 1) {
    const filters = Object.fromEntries(Object.entries({ ...form, page: page > 1 ? String(page) : '' }).filter(([, value]) => value !== ''));
    router.get(index().url, filters, { preserveState: true, replace: true });
}

function clear() {
    Object.keys(form).forEach((key) => (form[key] = ''));
    search();
}

const open = (file: ArchiveFileRow) => router.visit(show(file.number).url);
</script>

<template>
    <DocumentManagement title="Expedientes" :create-href="create().url" create-route="office.document_management.archive_files.create" :back-href="moduleIndex().url">
        <UiSearchPage
            :results-title="`Resultados: ${files.total}`" :columns="COLUMNS" :rows="rows" empty="No hay resultados de su búsqueda." :page="files.page" :pages="files.pages"
            @search="search()" @clear="clear" @open="open" @page="search"
        >
            <template #note>
                <ArchiveSetupNotices :notices="notices"></ArchiveSetupNotices>
                <UiAlert v-if="accessNotice" tone="warning">{{ accessNotice }}</UiAlert>
                <p v-else class="text-note text-muted">Abra un expediente con doble clic. Ve los de su dependencia y los que le compartieron.</p>
            </template>
            <template #filters>
                <UiInput id="file-search" v-model="form.search" class="ui-span-2" type="search" label="Buscar" placeholder="N°, asunto, serie o tercero"></UiInput>
                <UiSelect id="file-dependency" v-model="form.dependency" class="ui-span-2" label="Dependencia" :options="dependencyOptions" @change="search()"></UiSelect>
                <UiSelect id="file-status" v-model="form.status" label="Estado" :options="toOptions('Todos', options.statuses)" @change="search()"></UiSelect>
                <UiSelect id="file-stage" v-model="form.stage" label="Etapa" :options="toOptions('Todas', options.stages)" @change="search()"></UiSelect>
                <UiDateInput id="file-from" v-model="form.from" label="Abierto desde"></UiDateInput>
                <UiDateInput id="file-to" v-model="form.to" label="Hasta"></UiDateInput>
            </template>
            <template #cell-status="{ row }">
                <UiBadge :tone="FILE_BADGES[row.status as keyof typeof FILE_BADGES]" :label="row.status_label"></UiBadge>
                <span v-if="row.stage !== 'management'" class="ui-secondary">{{ row.stage_label }}</span>
            </template>
        </UiSearchPage>
    </DocumentManagement>
</template>
