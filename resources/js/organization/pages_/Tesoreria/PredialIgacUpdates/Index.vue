<script setup>
import Layout from '@/organization/Layouts/Default.vue';
import Table from '@/shared/components/SimpleTable.vue';
import { Link, router } from '@inertiajs/vue3';

const title = 'Actualizaciones IGAC';

defineProps({ predialIgacUpdates: Array });
</script>

<template>
    <Layout :title>
        <main class="p-4 pt-20 mx-auto text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>

            <section class="border-t-2 mt-2 pt-6">
                <Table
                    empty-message="No hay actualizaciones registradas."
                    :headers="['Id', 'Fecha de Elaboración', 'Tipo', 'Archivo', 'Usuario Responsable', 'Estado', 'Acción']"
                    :elements="predialIgacUpdates"
                    allow-create
                    @create="router.get(route('tesoreria.predial_igac_updates.create'))"
                >
                    <template #id="{ element }">{{ element.id }}</template>

                    <template #row="{ element }">
                        <td class="px-3 py-4">
                            {{ $date(element.created_at) }}
                        </td>

                        <td class="px-2 py-4">
                            {{ element.readable_type }}
                        </td>

                        <td class="px-3 py-4">
                            {{ element.filename }}
                        </td>

                        <td class="px-3 py-4">
                            {{ element.user?.name ?? 'Sin Usuario' }}
                        </td>

                        <td class="px-5 py-4">
                            <div class="flex flex-row justify-between">
                                <span v-if="element.processing" class="inline-flex items-center bg-gray-100 text-gray-800 text-xs font-medium px-2.5 py-0.5 rounded-full dark:bg-gray-900 dark:text-gray-300">
                                    <span class="w-2 h-2 me-1 bg-gray-500 rounded-full"></span>
                                    Procesando...
                                </span>
                                <span v-else-if="element.failed_at" class="inline-flex items-center bg-red-100 text-red-800 text-xs font-medium px-2.5 py-0.5 rounded-full dark:bg-red-900 dark:text-red-300">
                                    <span class="w-2 h-2 me-1 bg-red-500 rounded-full"></span>
                                    Fallido
                                </span>
                                <span v-else class="inline-flex items-center bg-green-100 text-green-800 text-xs font-medium px-2.5 py-0.5 rounded-full dark:bg-green-900 dark:text-green-300">
                                    <span class="w-2 h-2 me-1 bg-green-500 rounded-full"></span>
                                    Procesado
                                </span>
                            </div>
                        </td>

                        <td class="px-3 py-4 flex items-center justify-center">
                            <Link :href="route('tesoreria.predial_igac_updates.show', element.id)" class="text-white text-lg bg-gradient-to-r from-red-400 via-red-500 to-red-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-red-300 dark:focus:ring-red-800 font-medium rounded-lg px-4 py-2.5 text-center flex flex-row gap-3 items-center">
                                Ver

                                <svg class="w-6 h-6 pointer-events-none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 14v4.833A1.166 1.166 0 0 1 16.833 20H5.167A1.167 1.167 0 0 1 4 18.833V7.167A1.166 1.166 0 0 1 5.167 6h4.618m4.447-2H20v5.768m-7.889 2.121 7.778-7.778"/>
                                </svg>
                            </Link>
                        </td>
                    </template>
                </Table>
            </section>
        </main>
    </Layout>
</template>
