<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './EntityForm.vue';
import type { Entity } from '@/shared/types/models/Entity';
import type { EntityFormOptions } from '@/admin/types/EntityFormOptions';
import { destroy, update } from '@/actions/App/Http/Controllers/EntityController';

const { entity, modules, ...options } = defineProps<{
    entity: Entity,
    modules: string[],
} & EntityFormOptions>();

const form = useForm<Entity & { modules: string[] }>({ ...entity, modules: [...modules] });

function remove() {
    router.delete(destroy.url(entity as { id: string }));
}
</script>

<template>
    <Layout :title="`Editar entidad: '${entity.name}'`">
        <template #actions>
            <ActionButtons create-route="admin.entities.create" :back-href="route('admin.entities.index')"
                enable-submit @submit="form.put(update.url(entity as { id: string }))"
                disable-new-window
                disable-duplicate-window
            ></ActionButtons>
        </template>

        <Form :form v-bind="options"></Form>

        <button type="button" class="btn btn-outline-danger" @click="remove">Eliminar entidad</button>
    </Layout>
</template>
