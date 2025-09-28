<script setup>
import Layout from '@/organization/Layouts/Default.vue'
import Table from '@/shared/Components/SimpleTable.vue'
import { ref } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import { FwbButton, FwbModal } from 'flowbite-vue'
import axios from 'axios'

const title = 'Resoluciones que se actualizaron IGAC'

defineProps({ resoluciones: Array })

const isShowModal = ref(false)
const softDeleteId = ref(null)

function closeModal (accept) {
    if (accept) {
        axios.delete(route('update_igac.destroy', softDeleteId.value))
        .then(router.reload())
    }

    isShowModal.value = false
    softDeleteId.value = null
}

function showModal (id) {
    softDeleteId.value = id
    isShowModal.value = true
}

function softDelete(selectedElements) {
    selectedElements.forEach(async x =>
        await axios.delete(route('update_igac.destroy', x.id))
    )

    router.reload()
}
</script>

<template>
    <Layout :title="title">
        <main class="p-4 pt-20 text-gray-900 dark:text-white">
            <h1 class="text-3xl text-left">{{ title }}</h1>

            <section class="border-t-2 mt-2 pt-6">
                <FwbModal v-if="isShowModal" persistent>
                    <template #header>
                        <div class="flex items-center text-lg">
                            Advertencia!
                        </div>
                    </template>
                    <template #body>
                        <div class="p-4 md:p-5 text-center">
                            <svg class="mx-auto mb-4 text-gray-400 w-12 h-12 dark:text-gray-200" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 20 20">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 11V6m0 8h.01M19 10a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                            </svg>

                            <h3 class="mb-5 text-lg font-normal text-gray-500 dark:text-gray-400">Está seguro de querer anular esta actualización?</h3>

                            <FwbButton @click="closeModal(true)" color="red">
                                Sí, estoy seguro
                            </FwbButton>
                            <FwbButton @click="closeModal(false)" color="alternative" class="ms-4">
                                No, cancelar
                            </FwbButton>
                        </div>
                    </template>
                </FwbModal>

                <Table
                    empty-message="No hay resoluciones registradas."
                    soft-delete-text="Anular Selección"
                    :headers="['Id', 'Fecha de Elaboración', 'Nombre Archivo', 'Acción']"
                    :elements="resoluciones"
                    allow-create
                    @create="router.get(route('update_igac.create'))"
                    @soft-delete="softDelete"
                >
                    <template #id="{ element }">{{ element.id }}</template>

                    <template #row="{ element }">
                        <td class="px-3 py-4">
                            {{ $date(element.created_at) }}
                        </td>

                        <td class="px-3 py-4">
                            {{ element.filename }}
                        </td>


                        <td class="px-3 py-4 flex items-center justify-center">
                            <Link :href="route('update_igac.show', { update_igac: element.id })" class="text-white text-lg bg-gradient-to-r from-red-400 via-red-500 to-red-600 hover:bg-gradient-to-br focus:ring-4 focus:outline-none focus:ring-red-300 dark:focus:ring-red-800 font-medium rounded-lg px-4 py-2.5 text-center flex flex-row gap-3 items-center">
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
