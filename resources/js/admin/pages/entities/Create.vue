<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './EntityForm.vue';
import type { Entity } from '@/shared/types/models/Entity';
import type { EntityFormOptions } from '@/admin/types/EntityFormOptions';
import { store } from '@/actions/App/Http/Controllers/EntityController';
import entitiesRoutes from '@/routes/admin/entities';

const props = defineProps<EntityFormOptions>();

const form = useForm<Entity & { modules: string[] }>({
    tenant_id: null,
    parent_id: null,
    entity_level_id: null,
    name: '',
    slug: '',
    code: null,
    is_active: true,
    is_office_enabled: false,
    is_counter_enabled: false,
    branding: { logo: null, primary_color: null, secondary_color: null },
    modules: props.availableModules.map((module) => module.value),
});
</script>

<template>
    <Layout title="Crear entidad">
        <template #actions>
            <ActionButtons create-route="admin.entities.create" :create-href="entitiesRoutes.create().url" :back-href="entitiesRoutes.index().url"
                enable-submit @submit="form.post(store.url())"
                disable-new-window
                disable-duplicate-window
            ></ActionButtons>
        </template>

        <Form :form v-bind="props"></Form>
    </Layout>
</template>
