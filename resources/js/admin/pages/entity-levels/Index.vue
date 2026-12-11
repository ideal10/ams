<script setup lang="ts">
import { reactive, watch } from 'vue';
import { useForm, router, type InertiaForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/AdminLayout.vue';
import Table from '@/shared/components/Table.vue';
import type { EntityLevel } from '@/shared/types/models/Entity';
import { destroy, store, update } from '@/actions/App/Http/Controllers/EntityLevelController';

const { levels } = defineProps<{ levels: EntityLevel[] }>();

const newLevel = useForm({ name: '', sort_order: 0 });

type LevelForm = InertiaForm<{ name: string; sort_order: number }>;

// Rebuilt whenever the server sends the levels again (after add, save or delete).
const editForms = reactive<Record<number, LevelForm>>({});
watch(() => levels, (levels) => {
    for (const key of Object.keys(editForms)) {
        delete editForms[Number(key)];
    }
    for (const level of levels) {
        editForms[level.id] = useForm({ name: level.name, sort_order: level.sort_order });
    }
}, { immediate: true });

function add() {
    newLevel.post(store.url(), { onSuccess: () => newLevel.reset(), preserveScroll: true });
}
</script>

<template>
    <Layout title="Niveles de entidad">
        <Table :headers="['Nombre', 'Orden', 'Entidades', '']">
            <template #rows>
                <tr v-for="level in levels" :key="level.id">
                    <td>
                        <input type="text" class="form-control form-control-sm" :class="{ 'is-invalid': editForms[level.id].errors.name }" v-model="editForms[level.id].name">
                        <p class="invalid-feedback">{{ editForms[level.id].errors.name }}</p>
                    </td>
                    <td><input type="number" min="0" class="form-control form-control-sm" v-model.number="editForms[level.id].sort_order"></td>
                    <td class="text-center">{{ level.entities_count ?? 0 }}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-primary me-2" @click="editForms[level.id].put(update.url(level), { preserveScroll: true })">Guardar</button>
                        <button type="button" class="btn btn-sm btn-outline-danger" @click="router.delete(destroy.url(level), { preserveScroll: true })">Eliminar</button>
                    </td>
                </tr>
                <tr>
                    <td>
                        <input type="text" class="form-control form-control-sm" placeholder="Nuevo nivel" :class="{ 'is-invalid': newLevel.errors.name }" v-model="newLevel.name">
                        <p class="invalid-feedback">{{ newLevel.errors.name }}</p>
                    </td>
                    <td><input type="number" min="0" class="form-control form-control-sm" v-model.number="newLevel.sort_order"></td>
                    <td></td>
                    <td class="text-end"><button type="button" class="btn btn-sm btn-success" @click="add">Agregar</button></td>
                </tr>
            </template>
        </Table>
    </Layout>
</template>
