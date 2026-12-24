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
// The classifications of ProcessClassification.
const EVALUATION = '4';
const INPUT = '5';
const OUTPUT = '6';
/** From top to bottom: what directs the mission, the mission, and what holds it. */
const CORE = [{ key: '1', name: 'Procesos estratégicos', }, { key: '2', name: 'Procesos misionales', }, { key: '3', name: 'Procesos de apoyo', }];

const of = (classification: string) => props.processes.filter((process) => process.classification === classification);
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
                        <UiButton v-for="process in of(INPUT)" :key="process.number" block :label="process.name" @click="chosen = process"></UiButton>
                    </div>
                </UiPanel>

                <div class="flex min-w-0 flex-1 flex-col gap-gap">
                    <UiPanel v-for="band in CORE" :key="band.key" :title="band.name">
                        <div class="flex flex-wrap gap-2">
                            <UiButton v-for="process in of(band.key)" :key="process.number" variant="primary" :label="process.name" @click="chosen = process"></UiButton>
                            <p v-if="!of(band.key).length" class="text-note text-muted">Sin procesos</p>
                        </div>
                    </UiPanel>
                </div>

                <UiPanel title="Salidas" class="lg:w-56 lg:shrink-0">
                    <div class="flex flex-col gap-1">
                        <UiButton v-for="process in of(OUTPUT)" :key="process.number" block :label="process.name" @click="chosen = process"></UiButton>
                    </div>
                </UiPanel>
            </div>

            <!-- What comes out is evaluated, and what is learned goes back in. -->
            <UiPanel title="Evaluación y mejora">
                <div class="flex flex-wrap gap-2">
                    <UiButton v-for="process in of(EVALUATION)" :key="process.number" variant="primary" :label="process.name" @click="chosen = process"></UiButton>
                    <p v-if="!of(EVALUATION).length" class="text-note text-muted">Sin procesos</p>
                </div>
            </UiPanel>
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
