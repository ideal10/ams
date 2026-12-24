<script setup lang="ts">
import { computed, ref } from 'vue';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { UiAlert, UiButton, UiDetails, UiEmpty, UiModal, UiPanel } from '@ideal10/stylebook';
import { usePermissions } from '@/office/composables/usePermissions';
import { counted } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/mipg';
import { index as processesIndex } from '@/routes/office/mipg/processes';
import { index as documentsIndex } from '@/routes/office/mipg/quality_documents';
import type { MapProcess } from '@/office/types/qualityDocuments';

/** The active processes: what comes in, what the entity does with it, and what goes out. */
const props = defineProps<{ processes: MapProcess[] }>();

const { can } = usePermissions();
const INPUT = '5';
const OUTPUT = '6';
const BANDS = [{ key: '1', name: 'Estratégicos' }, { key: '2', name: 'Misionales' }, { key: '3', name: 'De apoyo' }, { key: '4', name: 'De evaluación' }];

const of = (classification: string) => props.processes.filter((process) => process.classification === classification);
const inputs = computed(() => of(INPUT));
const outputs = computed(() => of(OUTPUT));
const bands = computed(() => BANDS.map((band) => ({ ...band, processes: of(band.key) })));
const chosen = ref<MapProcess | null>(null);

const chosenDetails = computed(() => (chosen.value ? [
    { label: 'Código', value: chosen.value.number },
    { label: 'Prefijo', value: chosen.value.prefix },
    { label: 'Responsable', value: chosen.value.owner_name || 'Sin asignar', wide: true },
    { label: 'Dependencia', value: chosen.value.dependency_name || 'Sin asignar', wide: true },
    { label: 'Documentos de calidad', value: chosen.value.documents ? counted(chosen.value.documents, 'documento') : 'Ninguno', wide: true },
] : []));
</script>

<template>
    <DocumentManagement title="Mapa de Procesos" :back-href="moduleIndex().url">
        <UiAlert v-if="processes.length" tone="info">Los procesos activos de la entidad. Clic en uno para ver su responsable y sus documentos.</UiAlert>

        <div v-if="processes.length" class="flex min-h-0 flex-1 flex-col gap-gap overflow-auto">
            <div class="flex flex-col gap-gap lg:flex-row lg:items-stretch">
                <UiPanel title="Entradas" class="lg:w-56 lg:shrink-0">
                    <div class="flex flex-col gap-1">
                        <UiButton v-for="process in inputs" :key="process.number" block :label="process.name" @click="chosen = process"></UiButton>
                        <p v-if="!inputs.length" class="text-note text-muted">Sin entradas</p>
                    </div>
                </UiPanel>

                <div class="flex min-w-0 flex-1 flex-col gap-gap">
                    <UiPanel v-for="band in bands" :key="band.key" :title="band.name">
                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            <button v-for="process in band.processes" :key="process.number" type="button" class="flex w-full cursor-pointer flex-col items-start gap-0.5 rounded-control border border-line bg-surface px-2 py-1 text-left text-copy hover:bg-primary-soft" @click="chosen = process">
                                <span class="text-caption text-muted">{{ process.prefix }}</span>
                                <strong>{{ process.name }}</strong>
                                <span v-if="process.owner_name || process.dependency_name" class="text-note text-muted">{{ process.owner_name || process.dependency_name }}</span>
                            </button>
                            <p v-if="!band.processes.length" class="text-note text-muted">Sin procesos</p>
                        </div>
                    </UiPanel>
                </div>

                <UiPanel title="Salidas" class="lg:w-56 lg:shrink-0">
                    <div class="flex flex-col gap-1">
                        <UiButton v-for="process in outputs" :key="process.number" block :label="process.name" @click="chosen = process"></UiButton>
                        <p v-if="!outputs.length" class="text-note text-muted">Sin salidas</p>
                    </div>
                </UiPanel>
            </div>
        </div>
        <UiEmpty v-else title="No hay procesos activos" text="El mapa se arma con los procesos de la entidad.">
            <template v-if="can('mipg.processes.manage')" #actions>
                <UiButton variant="primary" label="Ir a Procesos" :href="processesIndex().url"></UiButton>
            </template>
        </UiEmpty>

        <template #dialogs>
            <UiModal :model-value="chosen !== null" :title="chosen?.name ?? ''" @update:model-value="chosen = null">
                <UiDetails :items="chosenDetails"></UiDetails>
                <template v-if="chosen?.documents && can('mipg.quality_documents.view')" #footer>
                    <UiButton variant="primary" icon="document" label="Ver documentos" :href="documentsIndex({ query: { process: chosen.number } }).url"></UiButton>
                </template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
