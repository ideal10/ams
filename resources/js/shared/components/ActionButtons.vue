<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Modal from '@/shared/components/Modal.vue';
import NewRecordLink from '@/shared/components/NewRecordLink.vue';

defineProps<{
    // Enable Actions
    enableCreate?: boolean,
    enableSubmit?: boolean,
    enablePdfExport?: boolean,
    enableExcelExport?: boolean,
    enableDelete?: boolean,
    deleteMessage?: string,

    /** Create page URL of the current resource, for show/edit/create pages ('Nuevo' as a link). */
    createHref?: string,
    /** Route name of that create page, checked against the shared `auth.creatableRoutes`. */
    createRoute?: string,

    // Navigation. Both are real links (never `history.back()`), so the target
    // is always the page that makes sense for the current context.
    /** Index page that lists/searches the records of the current context. */
    searchHref?: string,
    /** Edit page of the record being shown ('Editar', right after 'Buscar'). */
    editHref?: string,
    /** Parent page of the current one: the Index of a resource, the record of a nested list. */
    backHref?: string,

    // Disable Default Actions
    disableNewWindow?: boolean,
    disableDuplicateWindow?: boolean,
}>();

const emit = defineEmits(['create', 'submit', 'pdfExport', 'excelExport', 'delete']);

const confirmingDelete = ref(false);

function confirmDelete() {
    confirmingDelete.value = false;
    emit('delete');
}
</script>

<template>
    <div>
        <div class="d-flex gap-2 group-btn">
            <button v-if="enableCreate" class="btn btn-action" @click="$emit('create')">
                <span>Nuevo</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M440-440H200v-80h240v-240h80v240h240v80H520v240h-80v-240Z"></path></svg>
            </button>

            <NewRecordLink v-if="createHref && createRoute" :href="createHref" :route-name="createRoute"></NewRecordLink>

            <button v-if="enableSubmit" class="btn btn-action" @click="$emit('submit')">
                <span>Guardar</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M840-680v480q0 33-23.5 56.5T760-120H200q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h480l160 160Zm-80 34L646-760H200v560h560v-446ZM480-240q50 0 85-35t35-85q0-50-35-85t-85-35q-50 0-85 35t-35 85q0 50 35 85t85 35ZM240-560h360v-160H240v160Zm-40-86v446-560 114Z"></path></svg>
            </button>

            <Link v-if="searchHref" class="btn btn-action" :href="searchHref">
                <span>Buscar</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z"></path></svg>
            </Link>

            <Link v-if="editHref" class="btn btn-action" :href="editHref">
                <span>Editar</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.500 26t5.500 30q0 16-5.500 30.500T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"></path></svg>
            </Link>

            <button v-if="enableDelete" class="btn btn-action" @click="confirmingDelete = true">
                <span>Eliminar</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"></path></svg>
            </button>

            <button v-if="enablePdfExport" class="btn btn-action" @click="$emit('pdfExport')">
                <span>Exportar a PDF</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path d="M64 464l48 0 0 48-48 0c-35.3 0-64-28.7-64-64L0 64C0 28.7 28.7 0 64 0L229.5 0c17 0 33.3 6.7 45.3 18.7l90.5 90.5c12 12 18.7 28.3 18.7 45.3L384 304l-48 0 0-144-80 0c-17.7 0-32-14.3-32-32l0-80L64 48c-8.8 0-16 7.2-16 16l0 384c0 8.8 7.2 16 16 16zM176 352l32 0c30.9 0 56 25.1 56 56s-25.1 56-56 56l-16 0 0 32c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-48 0-80c0-8.8 7.2-16 16-16zm32 80c13.3 0 24-10.7 24-24s-10.7-24-24-24l-16 0 0 48 16 0zm96-80l32 0c26.5 0 48 21.5 48 48l0 64c0 26.5-21.5 48-48 48l-32 0c-8.8 0-16-7.2-16-16l0-128c0-8.8 7.2-16 16-16zm32 128c8.8 0 16-7.2 16-16l0-64c0-8.8-7.2-16-16-16l-16 0 0 96 16 0zm80-112c0-8.8 7.2-16 16-16l48 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-32 0 0 32 32 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-32 0 0 48c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-64 0-64z"></path></svg>
            </button>

            <button v-if="enableExcelExport" class="btn btn-action" @click="$emit('excelExport')">
                <span>Exportar a Excel</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512"><path d="M48 448V64c0-8.8 7.2-16 16-16H224v80c0 17.7 14.3 32 32 32h80V448c0 8.8-7.2 16-16 16H64c-8.8 0-16-7.2-16-16zM64 0C28.7 0 0 28.7 0 64V448c0 35.3 28.7 64 64 64H320c35.3 0 64-28.7 64-64V154.5c0-17-6.7-33.3-18.7-45.3L274.7 18.7C262.7 6.7 246.5 0 229.5 0H64zm90.9 233.3c-8.1-10.5-23.2-12.3-33.7-4.2s-12.3 23.2-4.2 33.7L161.6 320l-44.5 57.3c-8.1 10.5-6.3 25.5 4.2 33.7s25.5 6.3 33.7-4.2L192 359.1l37.1 47.6c8.1 10.5 23.2 12.3 33.7 4.2s12.3-23.2 4.2-33.7L222.4 320l44.5-57.3c8.1-10.5 6.3-25.5-4.2-33.7s-25.5-6.3-33.7 4.2L192 280.9l-37.1-47.6z"></path></svg>
            </button>

            <slot></slot> <!-- Custom buttons: downloads, then page-specific actions -->

            <button v-if="!disableNewWindow" class="btn btn-action" @click="$actions.newWindow">
                <span>Nueva ventana</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M320-120v-80h80v-80H160q-33 0-56.5-23.5T80-360v-400q0-33 23.5-56.5T160-840h640q33 0 56.5 23.5T880-760v400q0 33-23.5 56.5T800-280H560v80h80v80H320ZM160-360h640v-400H160v400Zm0 0v-400 400Z"></path></svg>
            </button>

            <button v-if="!disableDuplicateWindow" class="btn btn-action" @click="$actions.duplicateWindow">
                <span>Duplicar ventana</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M640-160v-360H160v360h480Zm80-200v-80h80v-360H320v200h-80v-200q0-33 23.5-56.5T320-880h480q33 0 56.5 23.5T880-800v360q0 33-23.5 56.5T800-360h-80ZM160-80q-33 0-56.5-23.5T80-160v-360q0-33 23.5-56.5T160-600h480q33 0 56.5 23.5T720-520v360q0 33-23.5 56.5T640-80H160Zm400-603ZM400-340Z"></path></svg>
            </button>

            <Link v-if="backHref" class="btn btn-action" :href="backHref">
                <span>Atrás</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M760-200v-160q0-50-35-85t-85-35H273l144 144-57 56-240-240 240-240 57 56-144 144h367q83 0 141.5 58.5T840-360v160h-80Z"></path></svg>
            </Link>

            <slot name="after-back-btn"></slot> <!-- Exit-like custom buttons, after "Atrás" -->
        </div>

        <Modal v-model="confirmingDelete" title="Confirmar eliminación">
            <p class="mb-0">{{ deleteMessage ?? '¿Confirmar eliminación?' }}</p>

            <template #footer>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="confirmingDelete = false">Cancelar</button>
                <button type="button" class="btn btn-sm btn-danger" @click="confirmDelete">Eliminar</button>
            </template>
        </Modal>
    </div>
</template>
