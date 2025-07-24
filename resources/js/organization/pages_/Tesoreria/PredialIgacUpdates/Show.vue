<script setup>
import Layout from '@/organization/Layouts/Default.vue';
import TimeElapsed from '@/Components/TimeElapsed.vue';
import ResultsR1 from './ResultsR1.vue';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps({ predialIgacUpdate: Object });

const title = 'Actualización IGAC #' + props.predialIgacUpdate.id;
</script>

<template>
    <Layout :title>
        <main class="p-4 pt-20 mx-auto text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>

            <section class="border-t-2 mt-2 pt-6">
                <h2 class="text-2xl text-left mb-5">Información</h2>

                <div class="relative overflow-x-auto">
                    <table class="w-full text-sm text-left rtl:text-right text-gray-500 dark:text-gray-400">
                        <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                            <tr>
                                <th scope="col" class="px-6 py-3">Id</th>
                                <th class="px-6 py-3">Archivo</th>
                                <th class="px-6 py-3">Tipo</th>
                                <th class="px-6 py-3">Cantidad de Registros Procesados</th>
                                <th class="px-6 py-3">Fecha de Inicio</th>
                                <th v-if="predialIgacUpdate.processing" class="px-6 py-3">Tiempo Transcurrido</th>
                                <th v-else-if="predialIgacUpdate.failed_at" class="px-6 py-3">Fecha de Error</th>
                                <th v-else class="px-6 py-3">Fecha de Finalización</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="bg-white border-b dark:bg-gray-800 dark:border-gray-700">
                                <th scope="row" class="px-6 py-4 font-medium text-gray-900 whitespace-nowrap dark:text-white">{{ predialIgacUpdate.id }}</th>
                                <td class="px-6 py-4"><a :href="route('tesoreria.predial_igac_updates.file', predialIgacUpdate.id)" class="text-blue-600 hover:text-blue-500 dark:hover:text-blue-700underline">{{ predialIgacUpdate.filename }}</a></td>
                                <td class="px-6 py-4">{{ predialIgacUpdate.readable_type }}</td>
                                <td class="px-6 py-4">{{ predialIgacUpdate.predial_igac_update_details_count ?? '0' }} registro(s)</td>
                                <td class="px-6 py-4">{{ $timestamp(predialIgacUpdate.created_at) }}</td>
                                <td v-if="predialIgacUpdate.processing" class="px-6 py-4"><TimeElapsed :date="predialIgacUpdate.created_at" /></td>
                                <td v-else-if="predialIgacUpdate.failed_at" class="px-6 py-4">{{ $timestamp(predialIgacUpdate.failed_at) }}</td>
                                <td v-else class="px-6 py-4">{{ $timestamp(predialIgacUpdate.finished_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="border-t-2 mt-2 pt-6">
                <div v-if="predialIgacUpdate.processing">
                    <div class="flex items-center justify-center h-96">
                        <svg aria-hidden="true" class="w-8 h-8 text-gray-200 animate-spin dark:text-gray-600 fill-blue-600" viewBox="0 0 100 101" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M100 50.5908C100 78.2051 77.6142 100.591 50 100.591C22.3858 100.591 0 78.2051 0 50.5908C0 22.9766 22.3858 0.59082 50 0.59082C77.6142 0.59082 100 22.9766 100 50.5908ZM9.08144 50.5908C9.08144 73.1895 27.4013 91.5094 50 91.5094C72.5987 91.5094 90.9186 73.1895 90.9186 50.5908C90.9186 27.9921 72.5987 9.67226 50 9.67226C27.4013 9.67226 9.08144 27.9921 9.08144 50.5908Z" fill="currentColor"/>
                            <path d="M93.9676 39.0409C96.393 38.4038 97.8624 35.9116 97.0079 33.5539C95.2932 28.8227 92.871 24.3692 89.8167 20.348C85.8452 15.1192 80.8826 10.7238 75.2124 7.41289C69.5422 4.10194 63.2754 1.94025 56.7698 1.05124C51.7666 0.367541 46.6976 0.446843 41.7345 1.27873C39.2613 1.69328 37.813 4.19778 38.4501 6.62326C39.0873 9.04874 41.5694 10.4717 44.0505 10.1071C47.8511 9.54855 51.7191 9.52689 55.5402 10.0491C60.8642 10.7766 65.9928 12.5457 70.6331 15.2552C75.2735 17.9648 79.3347 21.5619 82.5849 25.841C84.9175 28.9121 86.7997 32.2913 88.1811 35.8758C89.083 38.2158 91.5421 39.6781 93.9676 39.0409Z" fill="currentFill"/>
                        </svg>
                        <p class="ms-2 text-blue-600">Procesando...</p>
                    </div>
                </div>
                <div v-else-if="predialIgacUpdate.failed_at" class="flex items-center p-4 mb-5 text-sm text-red-800 rounded-lg bg-red-50 dark:bg-gray-800 dark:text-red-400" role="alert">
                    <svg class="flex-shrink-0 inline w-4 h-4 me-3" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5ZM9.5 4a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3ZM12 15H8a1 1 0 0 1 0-2h1v-3H8a1 1 0 0 1 0-2h2a1 1 0 0 1 1 1v4h1a1 1 0 0 1 0 2Z"/>
                    </svg>
                    <span class="sr-only">Error al procesar la actualización IGAC!</span>
                    <div>
                        {{ `[${$timestamp(predialIgacUpdate.failed_at)}] ${predialIgacUpdate.exception}` }}
                    </div>
                </div>
                <div v-else class="flex flex-col">
                    <h2 class="text-2xl text-left mb-5">Resultados</h2>

                    <ResultsR1 v-if="predialIgacUpdate.type === 'r1'" :predialIgacUpdate />
                </div>
            </section>
        </main>
    </Layout>
</template>
