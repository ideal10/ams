<script setup>
import Layout from '@/Layouts/PrivateMinimal.vue';
import { router } from '@inertiajs/vue3';

defineProps({ operadors: Array });

function edit(id) {
    console.log('Edit', id);
}
</script>

<template>
    <Layout allow-create @create="router.get(route('operadors.create'))">
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5">Buscar Operadores</h1>

        <table class="text-xs table-auto w-full m-2">
            <thead>
                <tr>
                    <th class="bg-bs-secondary text-center py-1">Código</th>
                    <th class="bg-bs-secondary text-start px-2">Nombre</th>
                    <th class="bg-bs-secondary text-center py-1">Estado</th>
                    <th class="bg-bs-secondary text-center py-1">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="operador in operadors" @dblclick="edit(operador.id)" class="bg-gray-100 hover:text-white hover:bg-bs-primary">
                    <td class="border-e-4 border-white text-center py-4">{{ operador.id }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ operador.nombre }}</td>
                    <td class="border-e-4 border-white text-center py-4">{{ operador.is_trashed ? 'Inactivo' : 'Activo' }}</td>
                    <td class="border-s-4 border-white text-center py-4">
                        <a href="#" class="text-blue-500 hover:text-blue-800">Editar</a>
                        <a href="#" class="text-red-500 hover:text-red-800">Eliminar</a>
                    </td>
                </tr>
            </tbody>
        </table>
    </Layout>
</template>
