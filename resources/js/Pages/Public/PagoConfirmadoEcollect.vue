<script setup>
import Layout from './Layout.vue';
import { ref } from 'vue';

defineProps({ tenant: Object, data: Object });

const formatCurrency = (value) =>
    new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP' }).format(value);

const redirectToHome = () => {
    window.location.href = route('public.index'); // Cambiar según la ruta deseada
};

// Función para imprimir
const printContent = () => {
    window.print();
};
</script>

<template>
    <Layout :tenant="tenant">
        <div class="flex justify-center xl:mt-36 xl:p-10 md:mt-48 mx-auto container ">
            <div class="p-4 lg:w-full lg:max-w-md md:w-full bg-white border border-gray-200 rounded-lg shadow dark:bg-gray-800 dark:border-gray-700 printable-area">
                <div class="relative flex flex-col items-center pb-10">
                    <svg class="bg-green-500 rounded-full relative h-20 w-20 -top-10 fill-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>
                    <h5 class="mb-1 lg:text-xl md:text-5xl font-medium text-gray-900 dark:text-white">
                        Transacción {{ data?.ReturnCode === 'SUCCESS' ? 'aprobada' : 'no aprobada' }}
                    </h5>
                    <span class="lg:text-sm md:text-4xl mt-4 text-gray-500 dark:text-gray-400">
                        {{ formatCurrency(data?.TransValue ?? 0) }}
                    </span>
                    <div class="mt-4 border-dashed border-2 w-full border-gray-300"></div>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Estado</p>
                    <span :class="{
                        'bg-green-500 text-white dark:bg-green-900 dark:text-green-300': data?.TranState === 'OK',
                        'bg-red-500 text-white dark:bg-red-900 dark:text-red-300': data?.TranState !== 'OK'
                    }" class="lg:text-xs md:text-2xl font-medium me-2 px-2.5 py-0.5 rounded">
                        {{ data?.TranState === 'OK' ? 'Pagado' : 'No Pagado' }}
                    </span>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Fecha</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ data?.BankProcessDate ? $date(data.BankProcessDate) : 'Fecha no disponible' }}
                    </p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Transacción</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ data?.FiName ?? 'N/A' }}
                    </p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Referencia</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">{{ data?.TrazabilityCode }}</p>
                </div>

                <div class="flex justify-center mt-6">
                    <button
                        @click="printContent"
                        class="bg-green-500 text-white font-bold py-2 px-4 rounded hover:bg-green-700 focus:outline-none focus:shadow-outline"
                    >
                        Imprimir
                    </button>
                </div>
                <!-- Botón para redirigir -->
                <div class="flex justify-center mt-6">
                    <button
                        @click="redirectToHome"
                        class="bg-blue-500 text-white font-bold py-2 px-4 rounded hover:bg-blue-700 focus:outline-none focus:shadow-outline"
                    >
                        Volver al Inicio
                    </button>
                </div>
            </div>
        </div>
    </Layout>
</template>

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
