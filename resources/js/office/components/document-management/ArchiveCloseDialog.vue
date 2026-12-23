<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { UiAlert, UiSelect } from '@ideal10/stylebook';
import DateField from '@/shared/components/date-picker/DateField.vue';
import DmAction from '@/office/components/document-management/DmAction.vue';
import DmDialog from '@/office/components/document-management/DmDialog.vue';
import DmField from '@/office/components/document-management/DmField.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { retentionOf } from '@/office/formatting/archiveFiles';
import { closing_options } from '@/routes/office/mipg/document_management/archive_files';
import type { ArchiveFileDetail, SeriesOption } from '@/office/types/documentManagement';

/** The window that closes a file: the day, and the series of the table in force that day. */
const props = defineProps<{ file: ArchiveFileDetail; today: string; sending: boolean }>();
const emit = defineEmits<{ confirm: [data: { series_id: string; date: string }]; close: [] }>();

const { busy, get } = useArchiveRequest();
const date = ref(props.today);
const seriesId = ref('');
const options = ref<{ series: SeriesOption[]; suggested: string | null; is_own_schedule: boolean }>({ series: [], suggested: null, is_own_schedule: true });
const series = computed(() => options.value.series.find(({ id }) => id === seriesId.value));
const seriesOptions = computed(() => options.value.series.map((option) => ({ value: option.id, label: `${option.code} - ${option.name} (${option.dependency_name})` })));

async function load() {
    const asked = date.value;
    if (!asked) {
        return;
    }
    const answer = await get<typeof options.value>(closing_options(props.file.number).url, { date: asked });
    if (answer && asked === date.value) {
        options.value = answer;
        seriesId.value = answer.suggested ?? '';
    }
}

onMounted(load);
</script>

<template>
    <DmDialog large title="Cerrar expediente" @close="emit('close')">
        <div class="flex flex-col gap-gap">
            <p class="text-copy">Al cerrarlo ya no recibe documentos y empieza a contar la retención, con la tabla vigente ese día. Imprima después la hoja de control o el índice para firmarlos.</p>
            <div class="flex flex-wrap items-end gap-gap">
                <DmField id="closing-date" label="Fecha de cierre" size="md" required><DateField id="closing-date" v-model="date" :min="file.last_date ?? undefined" :max="today" @change="load"></DateField></DmField>
                <DmField id="closing-series" label="Serie" size="xl" required>
                    <UiSelect id="closing-series" v-model="seriesId" placeholder="Seleccione la equivalente" :options="seriesOptions"></UiSelect>
                </DmField>
            </div>
            <UiAlert v-if="!options.is_own_schedule" tone="warning">La tabla cambió desde que se abrió el expediente: confirme la serie equivalente.</UiAlert>
            <p v-if="series" class="text-copy">Retención: {{ retentionOf(series) }}.</p>
        </div>
        <template #footer><DmAction kind="primary" icon="lock" label="Cerrar expediente" :disabled="busy || sending || !seriesId || !date" @click="emit('confirm', { series_id: seriesId, date })"></DmAction></template>
    </DmDialog>
</template>
