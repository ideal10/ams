<script setup>
import Layout from './Layout.vue';
import { ref } from 'vue';

defineProps({ tenant: Object, transaccion: Object });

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
        <div class="flex justify-center xl:mt-36 xl:p-10 md:mt-48 mx-auto container">
            <div v-if="transaccion.status == 'pending'" class="p-4 lg:w-full lg:max-w-md md:w-full bg-white border border-gray-200 rounded-lg shadow dark:bg-gray-800 dark:border-gray-700 printable-area">
                <div class="relative flex flex-col items-center pb-10">
                    <svg class="bg-red-500 rounded-full relative h-20 w-20 -top-10 fill-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512">
                        <path d="M342.6 150.6c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0L192 210.7 86.6 105.4c-12.5-12.5-32.8-12.5-45.3 0s-12.5 32.8 0 45.3L146.7 256 41.4 361.4c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0L192 301.3 297.4 406.6c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3L237.3 256 342.6 150.6z"/>
                    </svg>

                    <h5 class="mb-1 lg:text-xl md:text-5xl font-medium text-gray-900 dark:text-white">
                        Transacción pendiente
                    </h5>

                    <span class="lg:text-md md:text-4xl mt-4 text-gray-500 dark:text-gray-400">
                        {{ formatCurrency(0) }}
                    </span>

                    <div class="mt-4 border-dashed border-2 w-full border-gray-300"></div>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Estado</p>
                    <span :class="{
                        'bg-green-500 text-white dark:bg-green-900 dark:text-green-300': data?.TranState === 'OK',
                        'bg-red-500 text-white dark:bg-red-900 dark:text-red-300': data?.TranState !== 'OK'
                    }" class="lg:text-xs md:text-2xl font-medium me-2 px-2.5 py-0.5 rounded">
                        No Pagado
                    </span>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Fecha</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        Fecha no disponible
                    </p>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Razón Social:</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ tenant.nombre ?? 'Razón social no disponible' }}
                    </p>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">NIT:</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ tenant.nit ?? 'NIT no disponible' }}
                    </p>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Descripción del Pago</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        Impuesto Predial Unificado
                    </p>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Banco</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        Nombre de banco no disponible
                    </p>
                </div>

                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">No. Transacción Nuvei</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">{{ transaccion.tokenId }}</p>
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
            <div v-else-if="transaccion.data.transaction?.status" class="p-4 lg:w-full lg:max-w-md md:w-full bg-white border border-gray-200 rounded-lg shadow dark:bg-gray-800 dark:border-gray-700 printable-area">
                <div class="relative flex flex-col items-center pb-10">
                    <svg v-if="transaccion.data.transaction.status > 1" class="bg-red-500 rounded-full relative h-20 w-20 -top-10 fill-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512">
                        <path d="M342.6 150.6c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0L192 210.7 86.6 105.4c-12.5-12.5-32.8-12.5-45.3 0s-12.5 32.8 0 45.3L146.7 256 41.4 361.4c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0L192 301.3 297.4 406.6c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3L237.3 256 342.6 150.6z"/>
                    </svg>
                    <svg v-else class="bg-green-500 rounded-full relative h-20 w-20 -top-10 fill-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960">
                        <path d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/>
                    </svg>

                    <h5 class="mb-1 lg:text-xl md:text-5xl font-medium text-gray-900 dark:text-white">
                        Transacción {{ transaccion.data.transaction.status == 1 ? 'aprobada' : 'no aprobada' }}
                    </h5>
                    <span class="lg:text-md md:text-4xl mt-4 text-gray-500 dark:text-gray-400">
                        {{ formatCurrency(transaccion.data.transaction.amount ?? 0) }}
                    </span>
                    <div class="mt-4 border-dashed border-2 w-full border-gray-300"></div>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Estado</p>
                    <span :class="{
                        'bg-green-500 dark:bg-green-900 dark:text-green-300': transaccion.data.transaction.status == 1,
                        'bg-red-500 dark:bg-red-900 dark:text-red-300': transaccion.data.transaction.status > 1
                    }" class="text-white lg:text-xs md:text-2xl font-medium me-2 px-2.5 py-0.5 rounded">
                        {{ transaccion.data.transaction.status == 1 ? 'Pagado' : 'No Pagado' }}
                    </span>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Fecha</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ transaccion.data.transaction.paid_date ? $date(transaccion.data.transaction.paid_date) : 'Fecha no disponible' }}
                    </p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Razón Social:</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ tenant.nombre ?? 'Razón social no disponible' }}
                    </p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">NIT:</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ tenant.nit ?? 'NIT no disponible' }}
                    </p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Descripción del Pago</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        Impuesto Predial Unificado - Factura #{{ transaccion.data.transaction.order_description ?? 'N/A' }}
                    </p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">Banco</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">
                        {{ transaccion.data.transaction.bank_name ?? 'N/A' }}
                    </p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">No. Transacción Nuvei</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">{{ transaccion.data.transaction.ltp_id }}</p>
                </div>
                <div class="mb-4 flex justify-between px-4 py-2 border-b-2 border-gray-200">
                    <p class="lg:text-base md:text-3xl text-center text-gray-500 dark:text-white">No. Id Nuvei</p>
                    <p class="lg:text-base md:text-3xl text-center dark:text-white">{{ transaccion.data.transaction.id }}</p>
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
