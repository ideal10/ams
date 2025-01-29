<script setup>
import Layout from '../Layout.vue';
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const tenant = computed(() => page.props.tenant);

defineProps({ predialTransaction: Object });
</script>

<style scoped>
    @media print {
        /* Ocultar elementos no deseados */
        body * {
            visibility: hidden;
        }

        /* Mostrar solo el contenido del componente */
        .printable-area,
        .printable-area * {
            visibility: visible;
        }

        /* Asegurar que el área imprimible se ajuste a la página */
        .printable-area {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
        }
    }
</style>

<template>
    <Layout>
        <div class="flex justify-center xl:mt-36 xl:p-10 md:mt-48 mx-auto container">
            <div class="p-4 lg:w-full lg:max-w-md md:w-full bg-white border border-gray-200 rounded-lg shadow dark:bg-gray-800 dark:border-gray-700">
                <div class="relative flex flex-col items-center pb-10">
                    <svg class="bg-green-500 rounded-full relative h-20 w-20 -top-10 fill-white" xmlns="http://www.w3.org/2000/svg"  viewBox="0 -960 960 960" ><path d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>
                    <h5 class="mb-1 lg:text-xl md:text-5xl font-medium text-gray-900 dark:text-white">Transacción {{ predialTransaction.status ==  'success' ? 'Aprobada' : 'No Aprobada' }}</h5>
                    <span class="lg:text-sm md:text-4xl mt-4 text-gray-500 dark:text-gray-400">{{ $numbers.cop(predialTransaction.facturaPredial.data.totales.liquidacion) }}</span>
                    <div class="mt-4 border-dashed border-2 w-full border-gray-300"></div>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Estado</p>
                    <span v-if="predialTransaction.status === 'success'" class="bg-green-500 text-white lg:text-xs md:text-2xl font-medium me-2 px-2.5 py-0.5 rounded dark:bg-green-900 dark:text-green-300">Pagado</span>
                    <span v-else-if="predialTransaction.status === 'pending'" class="bg-yellow-200 text-black lg:text-xs md:text-2xl font-medium me-2 px-2.5 py-0.5 rounded dark:bg-yellow-400 dark:text-white">Pendiente</span>
                    <span v-else-if="predialTransaction.status === 'failed'" class="bg-red-500 text-white lg:text-xs md:text-2xl font-medium me-2 px-2.5 py-0.5 rounded dark:bg-red-700 dark:text-red-300">Fallido</span>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Fecha</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">{{ $date(predialTransaction.created_at) }}</p>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Transacción</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">{{ predialTransaction.id }}</p>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Factura</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">{{ predialTransaction.facturaPredial.id }}</p>
                </div>
            </div>
        </div>
    </Layout>
</template>
