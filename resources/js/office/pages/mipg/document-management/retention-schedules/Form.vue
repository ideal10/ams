<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { downloadFile } from '@/shared/embed/bridge';
import { UiAlert, UiBadge, UiButton, UiDateInput, UiFormGrid, UiFormRow, UiFormStatus, UiInput, UiModal, UiPanel, UiSegmented, UiSelect, UiTable, UiTabs, UiTextarea, type UiColumn, type UiTone } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { plain, shortDate } from '@/office/formatting/archive';
import * as schedules from '@/routes/office/mipg/document_management/retention_schedules';
import type { Dependency, RetentionSchedule, RetentionScheduleHeader, ScheduleStatus, SeriesRow } from '@/office/types/documentManagement';

/**
 * A version of the retention table: its series in a tab and the data of its
 * approval in the other. Only a draft is edited; the series are edited here
 * and saved with the whole version.
 */
const props = defineProps<{
    schedule: RetentionSchedule | null;
    series: SeriesRow[];
    options: { dependencies: Dependency[]; is_available: boolean; supports: Record<string, string>; dispositions: Record<string, string> };
}>();

/** The window's copy of a row, with its types as lines and its numbers as typed. */
type SeriesDraft = Omit<SeriesRow, 'dependency_code' | 'document_types' | 'management_years' | 'central_years'> & {
    dependency_code: number | '';
    document_types: string;
    management_years: string;
    central_years: string;
};

const TONES: Record<ScheduleStatus, UiTone> = { draft: 'warning', current: 'success', historical: 'neutral' };
const MAX_LINES = 10;

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();

const isNew = props.schedule === null;
const isDraft = props.schedule?.status === 'draft';
const canManage = can('mipg.retention_schedules.manage');
const canCreate = can('mipg.retention_schedules.create');
const isEditable = isNew || (isDraft && canManage);

const header = ref<{ [K in keyof RetentionScheduleHeader]: string }>({
    name: props.schedule?.name ?? '',
    approval_act: props.schedule?.approval_act ?? '',
    approval_date: props.schedule?.approval_date ?? '',
    validation_act: props.schedule?.validation_act ?? '',
    validation_date: props.schedule?.validation_date ?? '',
    registry_number: props.schedule?.registry_number ?? '',
    registry_date: props.schedule?.registry_date ?? '',
    notes: props.schedule?.notes ?? '',
});
const rows = ref<SeriesRow[]>([...props.series]);
const { hasChanges, allowLeaving } = useUnsavedChanges(() => [header.value, rows.value], () => isEditable);

const note = isNew
    ? 'Cargue las series desde la plantilla de Excel o agréguelas una por una. La versión queda en borrador.'
    : isEditable
        ? 'La versión está en borrador: puede modificarla hasta ponerla en vigencia.'
        : isDraft ? 'Solo puede consultar la versión.' : 'La versión ya fue aprobada y no cambia. Para modificar la tabla, duplíquela.';

// The table

const tab = ref('series');
const dependencyFilter = ref('');
const search = ref('');
const fileInput = ref<HTMLInputElement | null>(null);

const tabs = computed(() => [{ key: 'series', label: `Series (${rows.value.length})` }, { key: 'approval', label: 'Aprobación y registro' }]);
const columns = computed<UiColumn[]>(() => [
    { key: 'code', label: 'Código', nowrap: true },
    { key: 'dependency_name', label: 'Dependencia' },
    { key: 'series_name', label: 'Serie y subserie' },
    { key: 'document_types', label: 'Tipos documentales' },
    { key: 'support', label: 'Soporte', align: 'center' },
    { key: 'management_years', label: 'Gestión', align: 'center', nowrap: true },
    { key: 'central_years', label: 'Central', align: 'center', nowrap: true },
    { key: 'disposition', label: 'Disposición', align: 'center' },
    { key: 'procedure', label: 'Procedimiento' },
]);
const dispositionOptions = computed(() => Object.entries(props.options.dispositions).map(([value, label]) => ({ value, label })));
const supportOptions = computed(() => Object.entries(props.options.supports).map(([value, label]) => ({ value, label })));

const codeOf = (row: Pick<SeriesRow, 'office_code' | 'series_code' | 'subseries_code'>) => `${row.office_code}-${row.series_code}${row.subseries_code ? `.${row.subseries_code}` : ''}`;
const keyOf = (row: SeriesRow) => [row.dependency_code, row.series_code, row.subseries_code].join('|').toLowerCase();
const years = (count: number) => `${count} ${count === 1 ? 'año' : 'años'}`;
const dependencyName = (code: number | '', name = '') => name || (props.options.dependencies.find((dependency) => dependency.code === code)?.name ?? `Dependencia ${code}`);

const usedDependencies = computed(() => [...new Map(rows.value.map((row) => [row.dependency_code, { code: row.dependency_code, name: dependencyName(row.dependency_code, row.dependency_name) }])).values()]
    .sort((a, b) => a.name.localeCompare(b.name)));

const dependencyFilterOptions = computed(() => [{ value: '', label: 'Todas' }, ...usedDependencies.value.map(({ code, name }) => ({ value: String(code), label: name }))]);
const draftDependencyOptions = computed(() => draftDependencies.value.map(({ code, name }) => ({ value: code, label: name })));

const filteredRows = computed(() => {
    const text = plain(search.value);

    return rows.value.filter((row) => (dependencyFilter.value === '' || String(row.dependency_code) === dependencyFilter.value)
        && plain([codeOf(row), row.series_name, row.subseries_name, ...row.document_types].join(' ')).includes(text));
});

// The window of a series

const isWindowOpen = ref(false);
const edited = ref<SeriesRow | null>(null);
const draft = ref<SeriesDraft>(emptyDraft());

function emptyDraft(): SeriesDraft {
    return {
        dependency_code: '', dependency_name: '', office_code: '', series_code: '', series_name: '', subseries_code: '', subseries_name: '',
        document_types: '', support: 'physical', management_years: '', central_years: '', disposition: '', procedure: '',
    };
}

/** The active ones, plus the row's own when it no longer is. */
const draftDependencies = computed(() => {
    const code = draft.value.dependency_code;

    return code === '' || props.options.dependencies.some((dependency) => dependency.code === code)
        ? props.options.dependencies
        : [...props.options.dependencies, { code, name: dependencyName(code, draft.value.dependency_name) }];
});

function openSeries(row: SeriesRow | null) {
    edited.value = row;
    draft.value = row ? { ...row, document_types: row.document_types.join('\n'), management_years: String(row.management_years), central_years: String(row.central_years) } : emptyDraft();
    if (!row && dependencyFilter.value !== '') {
        draft.value.dependency_code = Number(dependencyFilter.value);
        proposeOffice();
    }
    isWindowOpen.value = true;
}

/** The office code the dependency already has in this version, or its own. */
function proposeOffice() {
    const other = rows.value.find((row) => row !== edited.value && row.dependency_code === draft.value.dependency_code);
    draft.value.office_code = other?.office_code ?? String(draft.value.dependency_code);
    draft.value.dependency_name = '';
}

/** What keeps the row from being added; the server checks it all again. */
function missingIn(row: SeriesDraft): string {
    const empty = Object.entries({
        'la dependencia': row.dependency_code, 'el código de la serie': row.series_code, 'el nombre de la serie': row.series_name,
        'los años en gestión': row.management_years, 'los años en central': row.central_years, 'la disposición final': row.disposition,
    }).filter(([, value]) => value === '').map(([name]) => name);
    if (empty.length) {
        return `Falta ${empty.join(', ')}.`;
    }
    if ((row.subseries_code === '') !== (row.subseries_name === '')) {
        return 'La subserie necesita código y nombre.';
    }
    if (![row.management_years, row.central_years].every((value) => /^\d{1,3}$/.test(value) && Number(value) <= 100)) {
        return 'Los años deben ser números enteros de 0 a 100.';
    }

    return '';
}

function applySeries() {
    const trimmed = Object.fromEntries(Object.entries(draft.value).map(([field, value]) => [field, typeof value === 'string' ? value.trim() : value])) as SeriesDraft;
    const missing = missingIn(trimmed);
    if (missing) {
        messages.alert(missing);
        return;
    }
    const code = Number(trimmed.dependency_code);
    const row: SeriesRow = {
        ...trimmed,
        dependency_code: code,
        dependency_name: dependencyName(code, trimmed.dependency_name),
        office_code: trimmed.office_code || String(code),
        document_types: [...new Set(trimmed.document_types.split('\n').map((type) => type.trim()).filter(Boolean))],
        management_years: Number(trimmed.management_years),
        central_years: Number(trimmed.central_years),
    };
    const others = rows.value.filter((other) => other !== edited.value);
    if (others.some((other) => keyOf(other) === keyOf(row))) {
        messages.alert(`El código ${codeOf(row)} ya está en la dependencia.`);
        return;
    }
    const office = others.find((other) => other.dependency_code === code)?.office_code;
    if (office !== undefined && office !== row.office_code) {
        messages.alert(`La dependencia ya usa el código de oficina ${office}.`);
        return;
    }
    if (edited.value) {
        rows.value.splice(rows.value.indexOf(edited.value), 1, row);
    } else {
        rows.value.push(row);
    }
    isWindowOpen.value = false;
}

async function removeSeries(row: SeriesRow) {
    if (await messages.confirm(`¿Quitar la serie ${codeOf(row)}?`)) {
        rows.value.splice(rows.value.indexOf(row), 1);
    }
}

async function loadTemplate(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file || (rows.value.length && !(await messages.confirm('¿Reemplazar las series?', `Las ${rows.value.length} series de la pantalla se cambian por las del archivo. Nada se guarda hasta que pulse Guardar.`)))) {
        return;
    }
    const answer = await send<{ series: SeriesRow[] }>(schedules.read_template(), { file }, ({ message, errors }) => {
        messages.alert([message, ...errors.slice(0, MAX_LINES), ...(errors.length > MAX_LINES ? [`Y ${errors.length - MAX_LINES} más.`] : [])].join('\n'));
    });
    if (answer) {
        rows.value = answer.series;
        dependencyFilter.value = '';
        search.value = '';
        tab.value = 'series';
        messages.success('Revíselas y pulse Guardar.', `${answer.series.length} series cargadas`);
    }
}

// Writing

async function finish(answer: Written | null, next: (answer: Written) => string) {
    if (answer) {
        await messages.success(answer.message);
        allowLeaving();
        router.visit(next(answer));
    }
}

const openVersion = (answer: Written) => schedules.show(answer.id ?? props.schedule!.number).url;

async function save() {
    if (busy.value || !isEditable) {
        return;
    }
    if (header.value.name.trim() === '') {
        messages.alert('Falta el nombre de la versión.');
        return;
    }
    if (await messages.confirm('¿Está seguro de guardar la versión?')) {
        const route = props.schedule ? schedules.update(props.schedule.number) : schedules.store();
        finish(await send(route, { ...header.value, series: JSON.stringify(rows.value), revision: props.schedule?.revision }), openVersion);
    }
}

/** The other actions work on what is saved, so they wait for the changes. */
function canAct(): boolean {
    if (hasChanges.value) {
        messages.alert('Hay cambios sin guardar. Guárdelos primero.');
    }

    return !busy.value && !hasChanges.value;
}

async function activate() {
    if (!canAct()) {
        return;
    }
    const date = await messages.ask('Poner en vigencia', 'Rige desde', { type: 'date', text: 'La versión ya no se podrá modificar y la vigente pasará a histórica.', button: 'Poner en vigencia' });
    if (date) {
        finish(await send(schedules.activate(props.schedule!.number), { date }), openVersion);
    }
}

async function register() {
    const number = await messages.ask('Registro en el RUSD', 'Número del registro', { value: header.value.registry_number ?? '', maxlength: 100, button: 'Seguir', missing: 'Escriba el número.' });
    const date = number && await messages.ask('Registro en el RUSD', 'Fecha del registro', { type: 'date', value: header.value.registry_date ?? '', button: 'Guardar' });
    if (number && date) {
        finish(await send(schedules.register(props.schedule!.number), { number, date }), openVersion);
    }
}

async function duplicate() {
    if (canAct() && (await messages.confirm('¿Duplicar la versión?', 'Se crea un borrador con las mismas series.'))) {
        finish(await send(schedules.duplicate(props.schedule!.number)), openVersion);
    }
}

async function remove() {
    if (await messages.confirm('¿Eliminar el borrador?', 'Se borran la versión y sus series.')) {
        finish(await send(schedules.destroy(props.schedule!.number)), () => schedules.index().url);
    }
}

function openFile(route: { url: string }) {
    if (canAct()) {
        window.open(route.url, '_blank');
    }
}
</script>

<template>
    <DocumentManagement
        title="Tabla de Retención Documental" :create-href="schedules.create().url" create-route="office.mipg.document_management.retention_schedules.create" :search-href="schedules.index().url" :back-href="schedules.index().url"
        :enable-submit="isEditable" :enable-pdf-export="!isNew" :enable-excel-export="!isNew" @submit="save" @pdf-export="openFile(schedules.pdf(schedule!.number))" @excel-export="canAct() && downloadFile(schedules.excel(schedule!.number).url, messages.alert)"
    >
        <div class="flex flex-wrap items-center justify-between gap-gap">
            <UiAlert tone="info">{{ note }}</UiAlert>
            <UiFormStatus v-if="isEditable" :mode="isNew ? 'creating' : 'editing'" :dirty="hasChanges"></UiFormStatus>
        </div>
        <UiAlert v-if="isEditable && !options.is_available" tone="danger">Financiero no responde y de allí salen las dependencias: por ahora no se pueden agregar series ni guardar.</UiAlert>

        <UiPanel icon="document" :title="schedule ? `Versión ${schedule.number}` : 'Versión nueva'">
            <template #actions>
                <UiBadge v-if="schedule" :tone="TONES[schedule.status]" :label="schedule.status_label"></UiBadge>
                <template v-if="schedule">
                    <UiButton v-if="isEditable" variant="danger-outline" size="sm" icon="trash" label="Eliminar" @click="remove"></UiButton>
                    <UiButton v-if="!isDraft && canManage && schedule.registry_number" size="sm" icon="check" label="Registro RUSD" @click="register"></UiButton>
                    <UiButton v-if="canCreate" size="sm" icon="copy" label="Duplicar" @click="duplicate"></UiButton>
                    <UiButton size="sm" icon="print" label="CCD en PDF" @click="openFile(schedules.chart(schedule.number))"></UiButton>
                    <UiButton v-if="isEditable" variant="primary" size="sm" icon="check" label="Poner en vigencia" @click="activate"></UiButton>
                    <UiButton v-if="!isDraft && canManage && !schedule.registry_number" variant="primary" size="sm" icon="check" label="Registro RUSD" @click="register"></UiButton>
                </template>
            </template>
            <div class="flex flex-col gap-gap">
                <UiInput id="schedule-name" v-model="header.name" label="Nombre de la versión" required maxlength="150" placeholder="Nombre de la versión" :readonly="!isEditable"></UiInput>
                <span class="text-note text-muted">{{ schedule ? `Versión ${schedule.number}` : 'Versión nueva' }}<template v-if="schedule?.effective_from"> · Vigente desde el {{ shortDate(schedule.effective_from) }}</template><template v-if="schedule?.effective_until"> hasta el {{ shortDate(schedule.effective_until) }}</template> · {{ rows.length }} series de {{ usedDependencies.length }} dependencias</span>
            </div>
        </UiPanel>

        <UiTabs v-model="tab" :tabs="tabs" label="Tabla de Retención Documental">
            <template #panel-series>
                <div class="flex min-h-0 flex-col gap-gap">
                    <UiFormRow>
                        <UiSelect id="schedule-dependency" v-model="dependencyFilter" label="Dependencia" :options="dependencyFilterOptions"></UiSelect>
                        <UiInput id="schedule-search" v-model="search" type="search" label="Buscar serie" placeholder="Código, serie o tipo documental"></UiInput>
                        <div v-if="isEditable" class="ui-span-auto flex items-end gap-gap">
                            <UiButton icon="download" label="Plantilla" title="Descargar la plantilla de Excel" @click="downloadFile(schedules.template().url, messages.alert)"></UiButton>
                            <UiButton icon="upload" label="Cargar Excel" @click="fileInput?.click()"></UiButton>
                            <input ref="fileInput" type="file" accept=".xlsx" class="hidden" @change="loadTemplate">
                            <UiButton icon="add" label="Agregar serie" @click="openSeries(null)"></UiButton>
                        </div>
                    </UiFormRow>
                    <UiTable
                        openable :removable="isEditable" remove-text="Quitar la serie" open-text="Doble clic para ver la serie" :row-key="keyOf" :columns="columns" :rows="filteredRows"
                        :empty="rows.length ? 'Ninguna serie coincide.' : 'La versión no tiene series.'" @open="openSeries" @remove="removeSeries"
                    >
                        <template #cell-code="{ row }">{{ codeOf(row) }}</template>
                        <template #cell-dependency_name="{ row }">{{ dependencyName(row.dependency_code, row.dependency_name) }}</template>
                        <template #cell-series_name="{ row }">{{ row.series_name }}<span class="ui-secondary">{{ row.subseries_name }}</span></template>
                        <template #cell-document_types="{ row }">{{ row.document_types.join('; ') }}</template>
                        <template #cell-support="{ row }">{{ options.supports[row.support] }}</template>
                        <template #cell-management_years="{ row }">{{ years(row.management_years) }}</template>
                        <template #cell-central_years="{ row }">{{ years(row.central_years) }}</template>
                        <template #cell-disposition="{ row }"><span :title="options.dispositions[row.disposition]">{{ row.disposition }}</span></template>
                    </UiTable>
                </div>
            </template>

            <template #panel-approval>
                <UiPanel title="Aprobación">
                    <div class="flex flex-col gap-gap">
                        <UiAlert tone="info">El acto y la convalidación se piden para ponerla en vigencia. El registro en el RUSD se puede escribir después; sin él no se podrán eliminar documentos.</UiAlert>
                        <fieldset class="m-0 min-w-0 border-0 p-0" :disabled="!isEditable">
                            <UiFormGrid :columns="3">
                                <UiInput id="schedule-act" v-model="header.approval_act" class="ui-span-2" label="Acto de aprobación" maxlength="200" placeholder="Acta del Comité o resolución"></UiInput>
                                <UiDateInput id="schedule-act-date" v-model="header.approval_date" label="Fecha del acto"></UiDateInput>
                                <UiInput id="schedule-validation" v-model="header.validation_act" class="ui-span-2" label="Acta de convalidación" maxlength="200" placeholder="Consejo Territorial de Archivos"></UiInput>
                                <UiDateInput id="schedule-validation-date" v-model="header.validation_date" label="Fecha de convalidación"></UiDateInput>
                                <UiInput id="schedule-registry" v-model="header.registry_number" class="ui-span-2" label="Registro en el RUSD" maxlength="100"></UiInput>
                                <UiDateInput id="schedule-registry-date" v-model="header.registry_date" label="Fecha del registro"></UiDateInput>
                                <UiTextarea id="schedule-notes" v-model="header.notes" class="ui-span-full" label="Observaciones" rows="3"></UiTextarea>
                            </UiFormGrid>
                        </fieldset>
                    </div>
                </UiPanel>
            </template>
        </UiTabs>

        <template #dialogs>
            <UiModal :model-value="isWindowOpen" size="lg" :title="!isEditable ? 'Serie' : edited ? 'Modificar serie' : 'Agregar serie'" @update:model-value="isWindowOpen = $event">
                <fieldset class="m-0 min-w-0 border-0 p-0" :disabled="!isEditable">
                    <UiFormGrid :columns="3">
                        <UiSelect id="series-dependency" v-model="draft.dependency_code" class="ui-span-2" label="Dependencia" required placeholder="Seleccione" :options="draftDependencyOptions" @update:model-value="proposeOffice"></UiSelect>
                        <UiInput id="series-office" v-model="draft.office_code" label="Código de la oficina" maxlength="20" title="El que usa la TRD para la dependencia"></UiInput>
                        <UiInput id="series-code" v-model="draft.series_code" label="Código de la serie" required maxlength="20"></UiInput>
                        <UiInput id="series-name" v-model="draft.series_name" class="ui-span-2" label="Serie" required maxlength="200"></UiInput>
                        <UiInput id="series-subcode" v-model="draft.subseries_code" label="Código de la subserie" maxlength="20"></UiInput>
                        <UiInput id="series-subname" v-model="draft.subseries_name" class="ui-span-2" label="Subserie" maxlength="200"></UiInput>
                        <UiTextarea id="series-types" v-model="draft.document_types" class="ui-span-full" label="Tipos documentales" hint="uno por línea" rows="4"></UiTextarea>
                        <UiSelect id="series-support" v-model="draft.support" label="Soporte" required :options="supportOptions"></UiSelect>
                        <UiInput id="series-management" v-model="draft.management_years" label="Años en archivo de gestión" required inputmode="numeric" maxlength="3"></UiInput>
                        <UiInput id="series-central" v-model="draft.central_years" label="Años en archivo central" required inputmode="numeric" maxlength="3"></UiInput>
                        <UiSegmented v-model="draft.disposition" class="ui-span-full" label="Disposición final" required aria-label="Disposición final" :options="dispositionOptions"></UiSegmented>
                        <UiTextarea id="series-procedure" v-model="draft.procedure" class="ui-span-full" label="Procedimiento" rows="3" placeholder="Qué se hace al terminar la retención"></UiTextarea>
                    </UiFormGrid>
                </fieldset>
                <template v-if="isEditable" #footer>
                    <UiButton variant="primary" icon="check" :label="edited ? 'Aplicar' : 'Agregar'" @click="applySeries"></UiButton>
                </template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
