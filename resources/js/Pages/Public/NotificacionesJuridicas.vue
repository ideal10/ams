<template>
    <Layout :tenant="tenant" v-slot="{ showModal, hideModal }">
        <ModalMostrarNotificacion :hideModal="hideModal"/>
        <div class="xl:mt-24 xl:p-10 md:mt-48 mx-auto container">
            <h2 class="text-2xl md:text-5xl text-center font-medium text-gray-900 dark:text-white mb-8 mt-5">Notificaciones jurídicas</h2>

            <label class="text-base md:text-lg text-gray-700 dark:text-white mb-8 mt-5">Total de resoluciones: {{ totalResoluciones }}</label>
            <br>
            <label for="" class="text-base md:text-lg text-gray-700 dark:text-white mb-8 mt-5 mr-4">Imprimir por lotes:</label>
            <select class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 mx-auto p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" v-model="loteSeleccionado">
                <opcion class="text-base md:text-lg" value="">Seleccione...</opcion>
                <option class="text-base md:text-lg" v-for="lote in selectorLotes" :key="lote.index" :value="lote.value">
                    {{ lote.label }}
                </option>
            </select>
            <button type="button" @click="imprimirPdfMasivo()" class="group inline-flex items-center space-x-2 lg:px-3 lg:py-2.5 md:px-3 md:py-5 lg:text-sm md:text-4xl font-medium text-center text-red-600 bg-white border border-red-600 rounded-lg hover:bg-red-600 hover:text-white  dark:bg-blue-600 dark:hover:bg-blue-700 dark:focus:ring-blue-800 m-2">
                <span>Ver PDF Masivo</span>
                <svg class="lg:w-3 lg:h-3 md:w-10 md:h-10 fill-red-600 group-hover:fill-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path d="M0 64C0 28.7 28.7 0 64 0L224 0l0 128c0 17.7 14.3 32 32 32l128 0 0 144-208 0c-35.3 0-64 28.7-64 64l0 144-48 0c-35.3 0-64-28.7-64-64L0 64zm384 64l-128 0L256 0 384 128zM176 352l32 0c30.9 0 56 25.1 56 56s-25.1 56-56 56l-16 0 0 32c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-48 0-80c0-8.8 7.2-16 16-16zm32 80c13.3 0 24-10.7 24-24s-10.7-24-24-24l-16 0 0 48 16 0zm96-80l32 0c26.5 0 48 21.5 48 48l0 64c0 26.5-21.5 48-48 48l-32 0c-8.8 0-16-7.2-16-16l0-128c0-8.8 7.2-16 16-16zm32 128c8.8 0 16-7.2 16-16l0-64c0-8.8-7.2-16-16-16l-16 0 0 96 16 0zm80-112c0-8.8 7.2-16 16-16l48 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-32 0 0 32 32 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-32 0 0 48c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-64 0-64z"/></svg>
            </button>

            <div class="mt-10 relative z-0 w-full mb-20 group">
                <input type="text" @input="search" id="search-input" class="block py-2.5 px-0 w-full lg:text-sm md:text-3xl text-gray-900 bg-transparent border-0 border-b-2 border-gray-300 appearance-none dark:text-white dark:border-gray-600 dark:focus:border-blue-500 focus:outline-none focus:ring-0 focus:border-blue-600 peer" placeholder=" " required />
                <label for="search-input" class="peer-focus:font-medium absolute lg:text-sm md:text-3xl text-gray-500 dark:text-gray-400 duration-300 transform -translate-y-6 scale-75 top-3 -z-10 origin-[0] peer-focus:start-0 rtl:peer-focus:translate-x-1/4 rtl:peer-focus:left-auto peer-focus:text-blue-600 peer-focus:dark:text-blue-500 peer-placeholder-shown:scale-100 peer-placeholder-shown:translate-y-0 peer-focus:scale-75 peer-focus:-translate-y-6">Buscar por identificacion, nombre, dirección o código catastral</label>
            </div>
            
            <div class="grid lg:grid-cols-3 md:grid-cols-1 lg:gap-4 md:gap-10">
                <div v-for="(resolucion, index) in resoluciones" :key="index">
                    <CardNotificacion :showModal="showModal" :resolucion="resolucion" />
                </div>
            </div>
        </div>
    </Layout>
</template>

<script lang="ts" setup>
import Layout from './Layout.vue'
import CardNotificacion from './Components/CardNotificacion.vue'
import ModalMostrarNotificacion from './Components/ModalMostrarNotificacion.vue'
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import { debounce } from 'lodash-es'

const props = defineProps({
    tenant: {
        type: Object,
        required: true
    },
    showModal: {
        type: Function,
        required: true
    },
    hideModal: {
        type: Function,
        required: true
    },
    resolucionesIndex: {
        type: Array,
        required: true
    },
    totalResoluciones: {
        type: Number,
        required: true
    }
})

const resoluciones = ref<any[]>([])  // Usa ref en lugar de reactive


resoluciones.value = props.resolucionesIndex // Asigna el valor inicial

const totalResoluciones = ref(props.totalResoluciones) // Usa ref para totalResoluciones

const lotes = ref(Math.ceil(totalResoluciones.value / 40))
const loteSeleccionado = ref(0)

const resolucionesPorLote = ref<any[]>([]) // Inicializa resolucionesPorLote
const selectorLotes = ref<any[]>([]) // Lista de opciones para seleccionar el lote

for (let i = 0; i < lotes.value; i++) {
    const start = i * 40
    const end = start + 40
    resolucionesPorLote.value.push({
        start: start,
        end: end,
        resoluciones: props.resolucionesIndex.slice(start, end)
    })

    selectorLotes.value.push({
        label: `Lote ${i + 1} (${start + 1} - ${end})`,
        index: i,
        value: `${start + 1}-${end}`
    })
}

/* watch(loteSeleccionado, (nuevoLote) => {
    resoluciones.value = resolucionesPorLote.value[nuevoLote]?.resoluciones || []
}) */

// Debounce fuera de la función
const debouncedSearch = debounce((value) => {
    axios.get(route('public.notifiaciones.buscar'), {
        params: { search: value }
    }).then(response => {
        resoluciones.value = response.data.resoluciones // Reasigna el valor correctamente
    }).catch(error => {
        console.error('Error al buscar las resoluciones:', error)
        alert('Error al buscar las resoluciones. Por favor, inténtelo de nuevo.')
    })
}, 400)

const imprimirPdfMasivo = () => {
    /* const loteActual = resolucionesPorLote.value[loteSeleccionado.value]
    if (!loteActual || !loteActual.resoluciones.length) {
        alert('No hay resoluciones en este lote.')
        return
    }

    const ids = loteActual.resoluciones.map(r => r.id) */

    if (!loteSeleccionado.value) {
        alert('Por favor, seleccione un lote.')
        return
    }

    window.open(route('public.notificaciones.downloadMasiva', { loteSeleccionado: loteSeleccionado.value }), '_blank')
}

function search(evt) {
    if(evt.target.value.length > 2) {
        debouncedSearch(evt.target.value)
    }else{
        resoluciones.value = []
    }

}

</script>

<style scoped>
/* Tu estilo aquí */
</style>

