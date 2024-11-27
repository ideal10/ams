<script setup>
import Layout from './Layout.vue';
import { ref } from 'vue';

defineProps({ tenant: Object, total: Number, idFactura: Number });

//console.log(idFactura);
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
            <form class="max-w-sm mx-auto">
                <div class="mb-5">
                    <label for="large-input" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Large input</label>
                    <input type="text" id="large-input" class="block w-full p-4 text-gray-900 border border-gray-300 rounded-lg bg-gray-50 text-base focus:ring-blue-500 focus:border-blue-500 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                </div>
                <div class="mb-5">
                    <label for="base-input" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Base input</label>
                    <input type="text" id="base-input" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                </div>
                <div>
                    <label for="small-input" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Small input</label>
                    <input type="text" id="small-input" class="block w-full p-2 text-gray-900 border border-gray-300 rounded-lg bg-gray-50 text-xs focus:ring-blue-500 focus:border-blue-500 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                </div>
            </form>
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
