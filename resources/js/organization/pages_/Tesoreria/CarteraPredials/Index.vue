<script setup>
import Layout from '@/organization/Layouts/Default.vue';
import Table from '@/shared/components/SimpleTable.vue';
//import StateIndicator from '@/Components/StateIndicator.vue';
import { router, Link } from '@inertiajs/vue3';

defineProps({ carteraPredials: Array });

const title = 'Carteras Prediales';
</script>

<template>
    <Layout :title>
        <main class="p-4 pt-20 text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>

            <section class="border-t-2 mt-2 pt-6">
                <Table
                    empty-message="No hay carteras registradas."
                    soft-delete-text="Anular Selección"
                    :headers="['Id', 'Fecha de Elaboración', 'Deuda Mínima', 'Cobrar a predios rurales?', 'Cobrar a predios urbanos?', 'Estado', 'Acción']"
                    :elements="carteraPredials"
                    allow-create
                    @create="router.get(route('tesoreria.cartera_predials.create'))"
                >
                    <template #id="{ element }">{{ element.id }}</template>

                    <template #row="{ element }">
                        <td class="px-3 py-4">
                            {{ $date(element.created_at) }}
                        </td>

                        <td class="px-2 py-4">
                            {{ $numbers.cop(element.min_deuda) }}
                        </td>

                        <td class="px-3 py-4">
                            {{ element.rurales ? 'Sí' : 'No' }}
                        </td>

                        <td class="px-3 py-4">
                            {{ element.urbanos ? 'Sí' : 'No' }}
                        </td>

                        <td class="px-5 py-4">
                            <div class="flex flex-row justify-between">
                                <StateIndicator :state="!element.processing" enabled="Procesado" disabled="Procesando..." />
                            </div>
                        </td>

                        <td class="px-3 py-4 flex items-center justify-center">
                            <Link :href="route('tesoreria.cartera_predials.show', element.id)" class="text-white text-lg bg-gradient-to-r from-red-400 via-red-500 to-red-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-red-300 dark:focus:ring-red-800 font-medium rounded-lg px-4 py-2.5 text-center flex flex-row gap-3 items-center">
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
