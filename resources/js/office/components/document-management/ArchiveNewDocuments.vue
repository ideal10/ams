<script setup lang="ts">
import { computed, markRaw, ref } from 'vue';
import { UiInput, UiPanel } from '@ideal10/stylebook';
import DateField from '@/shared/components/date-picker/DateField.vue';
import DmAction from '@/office/components/document-management/DmAction.vue';
import DmField from '@/office/components/document-management/DmField.vue';
import DmOptionField from '@/office/components/document-management/DmOptionField.vue';
import { useMessages } from '@/office/composables/useMessages';
import { fileSize } from '@/office/formatting/archive';
import { readFileName } from '@/office/formatting/archiveFiles';

export interface NewDocument {
    key: number;
    type: string;
    name: string;
    date: string;
    folios: string;
    /** Null for one in paper. */
    upload: File | null;
}

/**
 * The documents about to be added: the chosen files and the ones in paper,
 * each with its type, name and date. What the name of the file says comes
 * already proposed. They are sent by the page, on `save`.
 */
const props = defineProps<{ types: string[]; today: string; maxUploads: number; busy: boolean }>();
const documents = defineModel<NewDocument[]>({ required: true });
const emit = defineEmits<{ save: [] }>();

const messages = useMessages();
const isOver = ref(false);
let lastKey = 0;

const blank = (upload: File | null): NewDocument => ({ key: ++lastKey, type: '', name: '', date: '', folios: '', upload: upload && markRaw(upload) });

/** What a document still needs. */
const missingIn = (document: NewDocument) => Object.entries({
    'tipo documental': !document.type.trim(), nombre: !document.name.trim(), fecha: !document.date, folios: !document.upload && !(Number(document.folios) > 0),
}).filter(([, isMissing]) => isMissing).map(([name]) => name);

const incomplete = computed(() => documents.value.filter((document) => missingIn(document).length).length);

function addFiles(files: FileList | null | undefined) {
    const chosen = [...(files ?? [])];
    const room = props.maxUploads - documents.value.filter(({ upload }) => upload).length;
    // The browser gives them in any order; the file keeps the one they are added in.
    chosen.sort((a, b) => a.name.localeCompare(b.name, 'es', { numeric: true })).slice(0, room).forEach((file) => {
        documents.value.push({ ...blank(file), ...readFileName(file.name, props.types, props.today) });
    });
    if (chosen.length > room) {
        messages.alert(`Se agregan hasta ${props.maxUploads} archivos a la vez. Guarde estos y siga con los demás.`);
    }
}

function choose(event: Event) {
    const input = event.target as HTMLInputElement;
    addFiles(input.files);
    input.value = '';
}

function drop(event: DragEvent) {
    isOver.value = false;
    addFiles(event.dataTransfer?.files);
}

function move(index: number, steps: number) {
    documents.value.splice(index + steps, 0, ...documents.value.splice(index, 1));
}

function save() {
    const index = documents.value.findIndex((document) => missingIn(document).length);
    if (index >= 0) {
        messages.alert(`Documento ${index + 1}: falta ${missingIn(documents.value[index]).join(', ')}.`);
        return;
    }
    emit('save');
}
</script>

<template>
    <UiPanel title="Agregar documentos">
        <template #actions><DmAction icon="add" label="Agregar en papel" @click="documents.push(blank(null))"></DmAction></template>
        <div class="flex flex-col gap-gap">
            <label class="flex cursor-pointer flex-col items-center gap-0.5 rounded-panel border border-dashed border-line px-4 py-3 text-center text-copy hover:bg-sunken" :class="isOver ? 'bg-primary-soft' : ''" @dragover.prevent="isOver = true" @dragleave="isOver = false" @drop.prevent="drop">
                <input type="file" multiple class="sr-only" @change="choose">
                <strong>Clic para elegir los archivos, o arrástrelos aquí</strong>
                <span class="text-note text-muted">Hasta {{ maxUploads }} a la vez. Se suben al pulsar Agregar al expediente</span>
            </label>
            <ol v-if="documents.length" class="m-0 flex list-none flex-col gap-gap p-0">
                <li v-for="(document, index) in documents" :key="document.key" class="flex flex-col gap-1 rounded-panel border border-line bg-surface p-2">
                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-muted">{{ index + 1 }}</span>
                        <span class="min-w-0 flex-1 truncate"><template v-if="document.upload">{{ document.upload.name }} <span class="text-note text-muted">{{ fileSize(document.upload.size) }}</span></template><template v-else>En papel</template></span>
                        <span v-if="missingIn(document).length" class="text-note text-danger-text">Falta {{ missingIn(document).join(', ') }}</span>
                        <DmAction v-if="index > 0" icon="chevron-up" icon-only :title="`Subir el documento ${index + 1}`" @click="move(index, -1)"></DmAction>
                        <DmAction v-if="index < documents.length - 1" icon="chevron-down" icon-only :title="`Bajar el documento ${index + 1}`" @click="move(index, 1)"></DmAction>
                        <DmAction kind="danger" icon="remove" icon-only :title="`Quitar el documento ${index + 1}`" @click="documents.splice(index, 1)"></DmAction>
                    </div>
                    <div class="flex flex-wrap items-end gap-gap">
                        <DmField :id="`new-type-${document.key}`" label="Tipo documental" size="lg" required><DmOptionField :id="`new-type-${document.key}`" v-model="document.type" :options="types"></DmOptionField></DmField>
                        <DmField :id="`new-name-${document.key}`" label="Nombre" size="xl" required><UiInput :id="`new-name-${document.key}`" v-model="document.name" maxlength="300"></UiInput></DmField>
                        <DmField :id="`new-date-${document.key}`" label="Fecha" size="md" required><DateField :id="`new-date-${document.key}`" v-model="document.date" :max="today"></DateField></DmField>
                        <DmField v-if="!document.upload" :id="`new-folios-${document.key}`" label="Folios" size="md" required><UiInput :id="`new-folios-${document.key}`" v-model="document.folios" inputmode="numeric" maxlength="5"></UiInput></DmField>
                    </div>
                </li>
            </ol>
        </div>
        <template v-if="documents.length" #footer>
            <div class="flex items-center justify-between gap-2">
                <span class="text-note text-muted">{{ incomplete ? `Faltan datos en ${incomplete} de ${documents.length}.` : 'Revise los datos propuestos.' }} Quedan en el expediente en este orden.</span>
                <DmAction kind="primary" icon="approve" label="Agregar al expediente" :disabled="busy" @click="save"></DmAction>
            </div>
        </template>
    </UiPanel>
</template>
