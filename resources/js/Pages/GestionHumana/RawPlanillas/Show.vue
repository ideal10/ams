<script setup>
import Layout from '~Layouts/PrivateMinimal.vue';
import { router } from '@inertiajs/vue3';

const { rawPlanilla } = defineProps({ rawPlanilla: Object });
console.log('rawPlanilla:', rawPlanilla);
</script>

<template>
    <Layout @search="router.get(route('raw_planillas.index'))" allow-create @create="router.get(route('raw_planillas.create'))">
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5">Detalle Planilla</h1>

        <table class="text-xs table-auto w-full m-2">
            <thead>
                <tr>
                    <th class="bg-bs-secondary text-center py-1">Código</th>
                    <th class="bg-bs-secondary text-start px-2">Nombre Archivo</th>
                    <th class="bg-bs-secondary text-start px-2">Fecha de cargue</th>
                    <th class="bg-bs-secondary text-start px-2">Usuario responsable</th>
                    <th class="bg-bs-secondary text-start px-2">Operador</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="planilla in rawPlanilla.filter(p => p)" :key="planilla.id" @dblclick="router.get(route('raw_planillas.show', planilla.id))" class="bg-gray-100 hover:text-white hover:bg-bs-primary">
                    <td class="border-e-4 border-white text-center py-4">{{ planilla.id }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ planilla.filename }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ $date(planilla.created_at) }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ planilla.user?.name ?? 'Sin Usuario' }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ planilla.operador }}</td>
                </tr>
            </tbody>
        </table>
    </Layout>
</template>
