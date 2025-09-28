<script setup>
import Layout from '@/organization/Layouts/Default.vue'
import Form from '@/Pages/UpdateIgac/Form.vue'
import Results from '@/Pages/UpdateIgac/Results.vue'
import { router, Link } from '@inertiajs/vue3'
import { ref } from 'vue'

const title = 'Importar Resoluciones de Predial IGAC';
const step = ref(1);

const props = defineProps({ stepRes : Number, resoluciones: Array || [] });

props.stepRes == 2 ? step.value = 2 : step.value = 1;

const handleStep = () => {
    // Cambia el valor de 'step' a 2
    step.value = 2;
    // Realiza la redirección a la ruta deseada
    //router.push(route('update_igac.index'));
};

</script>

<template>
    <Layout :title="title">
        <main class="p-4 pt-20 max-w-screen-xl mx-auto text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>

            <section class="border-t-2 mt-2 pt-6">
                <ol class="flex items-center w-full text-sm font-medium text-center text-gray-500 dark:text-gray-400 sm:text-base">
                    <li :class="{ 'text-blue-600 dark:text-blue-500': step == 1 }" class="flex md:w-full items-center sm:after:content-[''] after:w-full after:h-1 after:border-b after:border-gray-200 after:border-1 after:hidden sm:after:inline-block after:mx-6 xl:after:mx-10 dark:after:border-gray-700">
                        <span class="flex items-center after:content-['/'] sm:after:hidden after:mx-2 after:text-gray-200 dark:after:text-gray-500">
                            <div v-if="step == 1">
                                <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 me-2.5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5Zm3.707 8.207-4 4a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L9 10.586l3.293-3.293a1 1 0 0 1 1.414 1.414Z"/>
                                </svg>
                            </div>
                            <div v-else>
                                <span class="me-2">1</span>
                            </div>
                            Subir <span class="hidden sm:inline-flex sm:ms-2">Archivo</span>
                        </span>
                    </li>
                    <li :class="{ 'text-blue-600 dark:text-blue-500': step == 2 }" class="flex md:w-full items-center after:content-[''] after:w-full after:h-1 after:border-b after:border-gray-200 after:border-1 after:hidden sm:after:inline-block after:mx-6 xl:after:mx-10 dark:after:border-gray-700">
                        <span class="flex items-center after:content-['/'] sm:after:hidden after:mx-2 after:text-gray-200 dark:after:text-gray-500">
                            <div v-if="step == 2">
                                <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 me-2.5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5Zm3.707 8.207-4 4a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L9 10.586l3.293-3.293a1 1 0 0 1 1.414 1.414Z"/>
                                </svg>
                            </div>
                            <div v-else>
                                <span class="me-2"></span>
                            </div>
                            Actualizado <span class="hidden sm:inline-flex sm:ms-2"></span>

                        </span>
                        <Link v-if="step == 2" :href="route('update_igac.show', { update_igac: resoluciones.id })" class="text-white text-lg bg-gradient-to-r from-red-400 via-red-500 to-red-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-red-300 dark:focus:ring-red-800 font-medium rounded-lg px-10 py-2.5 text-center flex flex-row gap-3 items-center w-full justify-center cursor-pointer">
                                Ver Resultados

                            <svg class="w-6 h-6 pointer-events-none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 14v4.833A1.166 1.166 0 0 1 16.833 20H5.167A1.167 1.167 0 0 1 4 18.833V7.167A1.166 1.166 0 0 1 5.167 6h4.618m4.447-2H20v5.768m-7.889 2.121 7.778-7.778"/>
                            </svg>
                        </Link>

                    </li>
                </ol>

                <div class="w-full mt-2">
                    <Transition name="fade" mode="out-in">
                        <component :is="step == 1 ? Form : ''" @step="handleStep"></component>
                    </Transition>
                </div>
            </section>
        </main>
    </Layout>
</template>
