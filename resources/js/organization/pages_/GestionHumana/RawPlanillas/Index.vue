<script setup>
import Layout from '@/Layouts/PrivateMinimal.vue';
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const page = usePage();
const success = computed(() => page.props.flash.success);

defineProps({ rawPlanillas: Array });

/*@dblclick="router.get(route('raw_planillas.show', rawPlanilla.id))"*/
</script>

<template>
    <Layout allow-create @create="router.get(route('raw_planillas.create'))" @search="router.reload()" allow-go-back>
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5 mb-5">Buscar Planillas</h1>

        <div v-if="success" class="bg-bs-success text-white p-2 rounded-lg m-4 mb-5">
            {{ success }}
        </div>

        <table class="text-xs table-auto w-full">
            <thead>
                <tr>
                    <th class="bg-bs-secondary text-center py-1">Código</th>
                    <th class="bg-bs-secondary text-start px-2">Nombre Archivo</th>
                    <th class="bg-bs-secondary text-start px-2">Fecha de cargue</th>
                    <th class="bg-bs-secondary text-start px-2">Usuario responsable</th>
                    <th class="bg-bs-secondary text-start px-2">Operador</th>
                    <th class="bg-bs-secondary text-start px-2">Estado</th>
                    <th class="bg-bs-secondary text-start px-2">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="rawPlanilla in rawPlanillas" @dblclick="router.get(route('raw_planillas.show', rawPlanilla.id))" class="bg-gray-100 hover:text-white hover:bg-bs-primary">
                    <td class="border-e-4 border-white text-center py-4">{{ rawPlanilla.id }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ rawPlanilla.filename }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ $date(rawPlanilla.created_at) }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ rawPlanilla.user?.name ?? 'Sin Usuario' }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ rawPlanilla.operador }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ rawPlanilla.aprobada ? 'Aprobada' : (rawPlanilla.is_trashed ? 'Anulada' : 'Activa') }}</td>
                    <td class="border-e-4 border-white py-4 px-2">
                        <!-- <button @click="" class="bg-bs-primary text-white p-1 rounded-lg">Ver</button> -->
                        <button v-if="!(rawPlanilla.aprobada || rawPlanilla.is_trashed)" @click="router.delete(route('raw_planillas.destroy', rawPlanilla.id))" class="bg-bs-primary text-white p-1 rounded-lg">Anular</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </Layout>
</template>
