<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { downloadFile } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { UiBadge, UiEmpty, UiFormRow, UiInput, UiPanel, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import { useMessages } from '@/office/composables/useMessages';
import { plain, shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/mipg';
import { changes, changes_excel, show } from '@/routes/office/mipg/quality_documents';
import { QUALITY_BADGES, type QualityChange } from '@/office/types/qualityDocuments';

/** The versions approved in a year, by month. */
const props = defineProps<{ year: number; years: number[]; versions: QualityChange[] }>();
const messages = useMessages();

const MONTHS = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
const filters = reactive({ search: '', month: 0, kind: '' as '' | 'changes' | 'published' });
const month = (row: QualityChange) => Number(row.approved_on?.slice(5, 7));
const yearOptions = computed(() => [...new Set([props.year, ...props.years])].sort((a, b) => b - a));

const shown = computed(() => props.versions.filter((row) => (!filters.month || month(row) === filters.month)
    && (filters.kind === '' || (filters.kind === 'changes' ? row.is_change : row.status !== 'repealed'))
    && plain(`${row.code} ${row.title} ${row.process_name} ${row.responsible_name} ${row.changes}`).includes(plain(filters.search))));
/** The latest month first, as the rows come. */
const months = computed(() => [...new Set(shown.value.map(month))].map((number) => ({ name: MONTHS[number - 1], rows: shown.value.filter((row) => month(row) === number) })));

const yearSelectOptions = computed(() => yearOptions.value.map((value) => ({ value, label: String(value) })));
const monthOptions = [{ value: 0, label: 'Todos' }, ...MONTHS.map((name, position) => ({ value: position + 1, label: name }))];
const kindOptions = [
    { value: '', label: 'Todas las versiones' },
    { value: 'changes', label: 'Solo mejoras y cambios' },
    { value: 'published', label: 'Solo de documentos que aplican' },
];
/** The tone of the status: the badge name without its prefix. */
const toneOf = (status: QualityChange['status']) => QUALITY_BADGES[status];

const columns: UiColumn[] = [
    { key: 'approved_on', label: 'Aprobado', align: 'center', nowrap: true, format: (value: string | null) => shortDate(value) },
    { key: 'code', label: 'Código', nowrap: true },
    { key: 'title', label: 'Documento' },
    { key: 'version', label: 'Versión', align: 'center' },
    { key: 'changes', label: 'Qué cambió' },
    { key: 'responsible_name', label: 'Responsable' },
    { key: 'status', label: 'Estado', align: 'center', fit: true },
];
</script>

<template>
    <DocumentManagement title="Historial de Cambios" enable-excel-export :back-href="moduleIndex().url" @excel-export="downloadFile(changes_excel({ query: { year } }).url, messages.alert)">
        <p class="text-note text-muted">Las versiones de los documentos de calidad por su fecha de aprobación. El Excel lleva todo el año.</p>
        <UiFormRow>
            <UiSelect
                id="changes-year"
                label="Año"
                :model-value="year"
                :options="yearSelectOptions"
                @update:model-value="(value) => router.get(changes().url, { year: value }, { preserveState: true })"
            ></UiSelect>
            <UiSelect id="changes-month" v-model="filters.month" label="Mes" :options="monthOptions"></UiSelect>
            <UiSelect id="changes-kind" v-model="filters.kind" label="Mostrar" :options="kindOptions" class="ui-span-2"></UiSelect>
            <UiInput id="changes-search" v-model="filters.search" type="search" label="Buscar" placeholder="Código, título, proceso o descripción" class="ui-span-2"></UiInput>
        </UiFormRow>
        <h2 class="text-note font-semibold text-copy">Resultados: {{ shown.length }}</h2>

        <div class="flex min-h-0 flex-1 flex-col gap-gap overflow-auto">
            <UiPanel v-for="group in months" :key="group.name" flush :title="group.name" :count="group.rows.length">
                <UiTable :columns="columns" :rows="group.rows" openable open-text="Doble clic para abrirlo" @open="(row: QualityChange) => router.visit(show(row.code).url)">
                    <template #cell-title="{ row }">
                        {{ row.title }}<span class="ui-secondary">{{ row.type_name }} · {{ row.process_name || 'Sin proceso' }}</span>
                    </template>
                    <template #cell-version="{ row }">{{ row.version || '—' }}</template>
                    <template #cell-changes="{ row }">{{ row.changes || (row.is_change ? 'Sin descripción' : '—') }}</template>
                    <template #cell-responsible_name="{ row }">{{ row.responsible_name || '—' }}</template>
                    <template #cell-status="{ row }">
                        <UiBadge :tone="toneOf(row.status)" :label="row.status_label"></UiBadge>
                    </template>
                </UiTable>
            </UiPanel>
            <UiEmpty v-if="!shown.length" :title="versions.length ? 'Nada coincide con la búsqueda.' : 'No se aprobaron versiones en el año.'"></UiEmpty>
        </div>
    </DocumentManagement>
</template>
