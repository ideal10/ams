<script setup lang="ts">
import { computed } from 'vue';
import { UiBadge, UiFormGrid, UiInput, UiPanel, UiSegmented, UiSelect, UiTextarea } from '@ideal10/stylebook';
import DateField from '@/shared/components/date-picker/DateField.vue';
import DmField from '@/office/components/document-management/DmField.vue';
import { retentionOf } from '@/office/formatting/archiveFiles';
import type { ArchiveFileDetail, ArchiveFileForm, ArchiveFileOptions } from '@/office/types/documentManagement';

/** The data of a file, when it is created and while it is open. */
const props = defineProps<{ options: ArchiveFileOptions; file: ArchiveFileDetail | null; partyName: string }>();
const form = defineModel<ArchiveFileForm>({ required: true });
defineEmits<{ pickParty: [] }>();

const series = computed(() => props.options.series.find(({ id }) => id === form.value.series_id));
/** The file hangs from a series of a table no longer in force. */
const isFormerSeries = computed(() => props.file !== null && props.file.series_id === form.value.series_id && !series.value);
const places = computed(() => props.options.locations.filter(({ archive }) => archive === 'management'));
const seriesOptions = computed(() => [
    ...(isFormerSeries.value ? [{ value: form.value.series_id, label: `${props.file?.series_code} - ${props.file?.series_name} (tabla anterior)` }] : []),
    ...props.options.series.map((option) => ({ value: option.id, label: `${option.code} - ${option.name} (${option.dependency_name})` })),
]);
const supportOptions = computed(() => Object.entries(props.options.supports).map(([value, label]) => ({ value, label })));
const accessOptions = computed(() => Object.entries(props.options.access_levels).map(([value, label]) => ({ value, label })));
const isInactivePlace = computed(() => form.value.location_id !== '' && !places.value.some(({ id }) => id === form.value.location_id));
const placeOptions = computed(() => [
    { value: '', label: 'Sin ubicar' },
    ...(isInactivePlace.value ? [{ value: form.value.location_id, label: `${props.file?.location} (inactiva)` }] : []),
    ...places.value.map((place) => ({ value: place.id, label: place.path })),
]);
</script>

<template>
    <UiPanel title="Datos del expediente">
        <template v-if="series" #actions><UiBadge tone="neutral" title="Retención de la serie, contada desde el cierre">{{ retentionOf(series) }}</UiBadge></template>
        <UiFormGrid :columns="4">
            <DmField id="file-series" label="Serie o subserie" size="full" required>
                <UiSelect id="file-series" v-model="form.series_id" placeholder="Seleccione" :options="seriesOptions"></UiSelect>
            </DmField>
            <DmField id="file-subject" label="Asunto" size="full" required><UiInput id="file-subject" v-model="form.subject" maxlength="300" placeholder="Lo que distingue este expediente de los demás de la serie"></UiInput></DmField>
            <div class="ui-span-2 flex flex-col gap-0.5">
                <span class="text-note text-muted">Tercero</span>
                <button type="button" class="flex w-full items-center gap-2 rounded-control border border-line bg-surface px-2 py-0.5 text-left text-copy hover:bg-sunken" @click="$emit('pickParty')">
                    <span v-if="form.party_identification"><strong class="mr-2">{{ form.party_identification }}</strong>{{ partyName }}</span>
                    <span v-else class="text-muted">Opcional. Clic para buscar por documento o nombre</span>
                </button>
            </div>
            <DmField id="file-opened" label="Fecha de apertura" required><DateField id="file-opened" v-model="form.opened_on" :max="options.today"></DateField></DmField>
            <UiSegmented v-model="form.support" label="Soporte" required :options="supportOptions"></UiSegmented>
            <UiSegmented v-model="form.access_level" class="ui-span-2" label="Acceso a la información" required :options="accessOptions"></UiSegmented>
            <DmField v-if="form.access_level !== 'public'" id="file-reason" label="Norma o motivo" size="full" required><UiInput id="file-reason" v-model="form.access_reason" maxlength="300" placeholder="Por qué la información no es pública"></UiInput></DmField>
            <template v-if="form.support !== 'electronic'">
                <DmField id="file-location" label="Ubicación" size="double">
                    <UiSelect id="file-location" v-model="form.location_id" :options="placeOptions"></UiSelect>
                </DmField>
                <DmField id="file-folder" label="Carpeta"><UiInput id="file-folder" v-model="form.folder" maxlength="20"></UiInput></DmField>
            </template>
            <DmField id="file-notes" label="Observaciones" size="full"><UiTextarea id="file-notes" v-model="form.notes" :rows="2" maxlength="1000"></UiTextarea></DmField>
        </UiFormGrid>
    </UiPanel>
</template>
