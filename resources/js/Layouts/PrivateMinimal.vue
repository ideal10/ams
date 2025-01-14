<script setup>
import { usePage, Head, router } from '@inertiajs/vue3';
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';

const page = usePage();
const user = computed(() => page.props.user);
const emit = defineEmits(['create', 'save', 'search', 'upload', 'exportPdf', 'exportExcel']);
defineProps({
    allowCreate: { type: Boolean, default: true },
    allowSave: { type: Boolean, default: false },
    allowSearch: { type: Boolean, default: true },
    allowUpload: { type: Boolean, default: false },
    allowExportPdf: { type: Boolean, default: false },
    allowExportExcel: { type: Boolean, default: false },
    allowGoBack: { type: Boolean, default: false },
});
const isDark = ref(user.value?.theme == 'dark' ?? document.querySelector('html').classList.contains('dark'));

onMounted(() => {
    if (user.value?.theme == 'dark') {
        document.querySelector('html').classList.add('dark');
    } else {
        document.querySelector('html').classList.remove('dark');
    }
});

function toggleTheme() {
    isDark.value = document.querySelector('html').classList.toggle('dark');

    axios.put(route('users.update', user.value.id), {
        theme: isDark.value ? 'dark' : 'light'
    });
}

function newWindow() {
    //window.open(windowTop.value.new, '_blank');
    top.postMessage({ action: 'newWindow' }, '*');
}

function duplicateWindow() {
    //window.open(windowTop.value.duplicate, '_blank');
    top.postMessage({ action: 'duplicateWindow' }, '*');
}
</script>

<style>
@tailwind components;
@layer components {
    .bs-btn {
        @apply py-[5.11667px] px-3 border border-bs-gray rounded-[5px] flex gap-2 justify-between items-center;
    }
}
</style>

<template>
    <div class="p-1 bg-white text-[0.815rem] flex gap-[0.3rem] items-start mb-1">
        <button v-if="allowCreate" @click="emit('create')" type="button" class="bs-btn hover:text-white hover:fill-white hover:bg-bs-primary-hover">
            <span>Nuevo</span>
            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M440-440H200v-80h240v-240h80v240h240v80H520v240h-80v-240Z"></path></svg>
        </button>
        <button v-if="allowSave" @click="emit('save')" type="button" class="bs-btn hover:text-white hover:fill-white hover:bg-bs-primary-hover">
            <span>Guardar</span>
            <svg class="w-5 h-5" viewBox="0 -960 960 960"><path d="M840-680v480q0 33-23.5 56.5T760-120H200q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h480l160 160Zm-80 34L646-760H200v560h560v-446ZM480-240q50 0 85-35t35-85q0-50-35-85t-85-35q-50 0-85 35t-35 85q0 50 35 85t85 35ZM240-560h360v-160H240v160Zm-40-86v446-560 114Z"/></svg>
        </button>
        <button v-if="allowSearch" @click="emit('search')" type="button" class="bs-btn hover:text-white hover:fill-white hover:bg-bs-primary-hover">
            <span>Buscar</span>
            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z"></path></svg>
        </button>
        <button @click="newWindow" type="button" class="bs-btn hover:text-white hover:fill-white hover:bg-bs-primary-hover">
            <span>Nueva ventana</span>
            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M320-120v-80h80v-80H160q-33 0-56.5-23.5T80-360v-400q0-33 23.5-56.5T160-840h640q33 0 56.5 23.5T880-760v400q0 33-23.5 56.5T800-280H560v80h80v80H320ZM160-360h640v-400H160v400Zm0 0v-400 400Z"></path></svg>
        </button>
        <button @click="duplicateWindow" type="button" class="bs-btn hover:text-white hover:fill-white hover:bg-bs-primary-hover">
            <span>Duplicar pantalla</span>
            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M640-160v-360H160v360h480Zm80-200v-80h80v-360H320v200h-80v-200q0-33 23.5-56.5T320-880h480q33 0 56.5 23.5T880-800v360q0 33-23.5 56.5T800-360h-80ZM160-80q-33 0-56.5-23.5T80-160v-360q0-33 23.5-56.5T160-600h480q33 0 56.5 23.5T720-520v360q0 33-23.5 56.5T640-80H160Zm400-603ZM400-340Z"></path></svg>
        </button>
        <button v-if="allowExportPdf" @click="emit('exportPdf')" type="button" class="bs-btn text-white fill-white bg-bs-danger hover:bg-bs-danger-hover">
            <span>Exportar PDF</span>
            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path d="M64 464l48 0 0 48-48 0c-35.3 0-64-28.7-64-64L0 64C0 28.7 28.7 0 64 0L229.5 0c17 0 33.3 6.7 45.3 18.7l90.5 90.5c12 12 18.7 28.3 18.7 45.3L384 304l-48 0 0-144-80 0c-17.7 0-32-14.3-32-32l0-80L64 48c-8.8 0-16 7.2-16 16l0 384c0 8.8 7.2 16 16 16zM176 352l32 0c30.9 0 56 25.1 56 56s-25.1 56-56 56l-16 0 0 32c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-48 0-80c0-8.8 7.2-16 16-16zm32 80c13.3 0 24-10.7 24-24s-10.7-24-24-24l-16 0 0 48 16 0zm96-80l32 0c26.5 0 48 21.5 48 48l0 64c0 26.5-21.5 48-48 48l-32 0c-8.8 0-16-7.2-16-16l0-128c0-8.8 7.2-16 16-16zm32 128c8.8 0 16-7.2 16-16l0-64c0-8.8-7.2-16-16-16l-16 0 0 96 16 0zm80-112c0-8.8 7.2-16 16-16l48 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-32 0 0 32 32 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-32 0 0 48c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-64 0-64z"></path></svg>
        </button>
        <button v-if="allowExportExcel" @click="emit('exportExcel')" type="button" class="bs-btn text-white fill-white bg-bs-success hover:bg-bs-success-hover">
            <span>Exportar Excel</span>
            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512"><path d="M48 448V64c0-8.8 7.2-16 16-16H224v80c0 17.7 14.3 32 32 32h80V448c0 8.8-7.2 16-16 16H64c-8.8 0-16-7.2-16-16zM64 0C28.7 0 0 28.7 0 64V448c0 35.3 28.7 64 64 64H320c35.3 0 64-28.7 64-64V154.5c0-17-6.7-33.3-18.7-45.3L274.7 18.7C262.7 6.7 246.5 0 229.5 0H64zm90.9 233.3c-8.1-10.5-23.2-12.3-33.7-4.2s-12.3 23.2-4.2 33.7L161.6 320l-44.5 57.3c-8.1 10.5-6.3 25.5 4.2 33.7s25.5 6.3 33.7-4.2L192 359.1l37.1 47.6c8.1 10.5 23.2 12.3 33.7 4.2s12.3-23.2 4.2-33.7L222.4 320l44.5-57.3c8.1-10.5 6.3-25.5-4.2-33.7s-25.5-6.3-33.7 4.2L192 280.9l-37.1-47.6z"/></svg>
        </button>
        <button v-if="allowGoBack" @click="$goBack" type="button" class="bs-btn bg-bs-success text-white fill-white hover:bg-bs-success-hover">
            <span>Atrás</span>
            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M760-200v-160q0-50-35-85t-85-35H273l144 144-57 56-240-240 240-240 57 56-144 144h367q83 0 141.5 58.5T840-360v160h-80Z"/></svg>
        </button>
    </div>

    <slot />
</template>
