<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/AdminLayout.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Form from './EntityForm.vue';
import type { Entity } from '@/shared/types/models/Entity';
import type { EntityFormOptions } from '@/admin/types/EntityFormOptions';
import { destroy, update } from '@/actions/App/Http/Controllers/EntityController';
import entitiesRoutes from '@/routes/admin/entities';

const { entity, urls, modules, ...options } = defineProps<{
    entity: Entity,
    urls: { financiero: string | null, counter: string | null, office: string | null },
    modules: string[],
} & EntityFormOptions>();

/** Built from the saved subdomain and portals; they change after saving. */
const links = [
    { label: 'Financiero', url: urls.financiero, missing: 'Sin subdominio' },
    { label: 'Pagos y consultas (Counter)', url: urls.counter, missing: 'Portal no disponible' },
    { label: 'Acceso funcionarios (Office)', url: urls.office, missing: 'Portal no disponible' },
];

const form = useForm<Entity & { modules: string[] }>({ ...entity, modules: [...modules] });

function remove() {
    router.delete(destroy.url(entity as { id: string }));
}
</script>

<template>
    <Layout :title="`Editar entidad: '${entity.name}'`">
        <template #actions>
            <ActionButtons create-route="admin.entities.create" :create-href="entitiesRoutes.create().url" :back-href="entitiesRoutes.index().url"
                enable-submit @submit="form.put(update.url(entity as { id: string }))"
                disable-new-window
                disable-duplicate-window
                disable-go-back
            ></ActionButtons>
        </template>

        <div class="mb-5">
            <h3 class="mb-3">Enlaces</h3>
            <dl class="row mb-0">
                <template v-for="link in links" :key="link.label">
                    <dt class="col-sm-3">{{ link.label }}</dt>
                    <dd class="col-sm-9">
                        <a v-if="link.url" :href="link.url" target="_blank" rel="noopener">{{ link.url }}</a>
                        <span v-else class="text-body-secondary">{{ link.missing }}</span>
                    </dd>
                </template>
            </dl>
        </div>

        <Form :form v-bind="options"></Form>

        <button type="button" class="btn btn-outline-danger" @click="remove">Eliminar entidad</button>
    </Layout>
</template>
