<script setup>
import Layout from '@/organization/Layouts/Default.vue'
import Table from '@/shared/components/SimpleTable.vue'
import { router, Link } from '@inertiajs/vue3'

const props = defineProps({ errors: Object, resolucion: Number, data: Array || [] })
const title = 'Resolución IGAC #' + props.resolucion + ' de actualización';

const dataTipo = props.data.resData.filter(dato => dato.tipo_registro === 1)


</script>

<template>
    <Layout :title="title">
        <main class="p-4 pt-20 mx-auto text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>

            <section class="border-t-2 mt-2 pt-6">
                <h2 class="text-2xl text-left mb-5">Información de actualización IGAC</h2>

                <div class="relative overflow-x-auto mb-5">
                    <table class="w-full text-sm text-left rtl:text-right text-gray-500 dark:text-gray-400">
                        <tbody>
                            <tr class="bg-white dark:bg-gray-800">
                                <th scope="row" class="text-xs text-gray-700 uppercase bg-gray-100 dark:bg-gray-700 dark:text-gray-400 px-6 py-3 w-96">
                                    Nombre del archivo de actualización IGAC
                                </th>
                                <th scope="row" class="px-6 py-4 font-medium text-gray-900 whitespace-nowrap dark:text-white">
                                    {{ props.data.originalName }}
                                </th>

                                <th>
                                    <Link :href="route('update_igac.index')" class="text-white text-lg bg-gradient-to-r from-blue-400 via-blue-500 to-blue-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-blue-300 dark:focus:ring-blue-800 font-medium rounded-lg px-10 py-2.5 text-center flex flex-row gap-3 items-center justify-center cursor-pointer">
                                            Ver Listado de actualizaciones

                                        <svg class="w-6 h-6 pointer-events-none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 14v4.833A1.166 1.166 0 0 1 16.833 20H5.167A1.167 1.167 0 0 1 4 18.833V7.167A1.166 1.166 0 0 1 5.167 6h4.618m4.447-2H20v5.768m-7.889 2.121 7.778-7.778"/>
                                        </svg>
                                    </Link>
                                </th>

                                <th>
                                    <Link :href="route('update_igac.create')" class="text-white text-lg bg-gradient-to-r from-green-400 via-green-500 to-green-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-green-300 dark:focus:ring-green-800 font-medium rounded-lg px-10 py-2.5 text-center flex flex-row gap-3 items-center justify-center cursor-pointer">
                                            Cargar nueva actualización

                                        <svg class="w-6 h-6 pointer-events-none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24">
                                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 14v4.833A1.166 1.166 0 0 1 16.833 20H5.167A1.167 1.167 0 0 1 4 18.833V7.167A1.166 1.166 0 0 1 5.167 6h4.618m4.447-2H20v5.768m-7.889 2.121 7.778-7.778"/>
                                        </svg>
                                    </Link>
                                </th>

                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="border-t-2 mt-2 pt-6">
                <div class="flex flex-row justify-between">
                    <h2 class="text-2xl text-left mb-5">Detalle de la actualización</h2>
                </div>

                <div class="relative overflow-x-auto mb-5 highlight">

                    <Table
                        empty-message="No hay predios actualizados."
                        :headers="['','Catastral', 'Vigencia', 'Tipo', 'Documento', 'Propietario', 'Dirección', 'Destino económico', 'Hectareas', 'Mts cuadrados', 'Area construida', 'Avalúo', 'Acción']"
                        :elements="dataTipo"
                    >
                        <template #row="{ element }" ">
                            <td class="px-3 py-4">
                                {{ element.codigo_catastro }}
                            </td>

                            <td class="px-3 py-4">
                                {{ $date(element.vigencia) }}
                            </td>

                            <td class="px-3 py-4 text-center">
                                {{ element.tipo_documento }}
                            </td>

                            <td class="px-2 py-4 text-center">
                                {{ element.documento }}
                            </td>

                            <td class="px-2 py-4">
                                {{ element.nombre_propietario }}
                            </td>

                            <td class="px-2 py-4">
                                {{ element.direccion }}
                            </td>

                            <td class="px-2 py-4 text-center">
                                {{ element.codigo_destino_economico }}
                            </td>

                            <td class="px-2 py-4 text-center">
                                {{ element.hectareas }}
                            </td>

                            <td class="px-2 py-4 text-center">
                                {{ element.metros_cuadrados }}
                            </td>

                            <td class="px-2 py-4 text-center">
                                {{ element.area_construida }}
                            </td>

                            <td class="px-2 py-4 text-right">
                                {{ $numbers.cop(element.valor_avaluo) }}
                            </td>

                            <td class="px-2 py-4 text-center" :class="element.cancela_inscribe === 'C' ? 'text-white text-lg bg-gradient-to-r from-red-400 via-red-500 to-red-600 hover:bg-gradient-to-br  focus:ring-red-300 dark:focus:ring-red-800 font-medium rounded-lg text-center' : 'text-white text-lg bg-gradient-to-r from-green-400 via-green-500 to-green-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-green-300 dark:focus:ring-green-800 font-medium rounded-lg px-10 py-2.5 text-center'">
                                {{ element.cancela_inscribe === 'C' ? 'Cancela' : 'Inscribe' }}
                            </td>
                        </template>
                    </Table>
                </div>
            </section>
        </main>
    </Layout>
</template>
