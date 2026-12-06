<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Entity } from '@/shared/types/models/Entity';
import { create, edit } from '@/actions/App/Http/Controllers/EntityController';

defineProps<{ entities: LengthAwarePaginator<Entity> }>();

const filters = ref({
    search: new URLSearchParams(window.location.search).get('search') ?? null,
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout title="Entidades">
        <template #actions>
            <ActionButtons enable-create disable-new-window disable-duplicate-window disable-go-back
                @create="router.get(create())"
            ></ActionButtons>
        </template>

        <div id="filters" class="mb-3 row p-1">
            <div class="col">
                <label class="col-form-label-sm" for="filter-search">Buscar</label>
                <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
            </div>
        </div>

        <Table :headers="['Nombre', 'Slug', 'Nivel', 'Entidad padre', 'Tenant', 'Portales', 'Activa']">
            <template #rows>
                <tr v-for="entity in entities.data" :key="entity.id" @dblclick="router.get(edit(entity as { id: string }))">
                    <td>{{ entity.name }}</td>
                    <td class="text-center">{{ entity.slug }}</td>
                    <td class="text-center">{{ entity.level?.name ?? '—' }}</td>
                    <td class="text-center">{{ entity.parent?.name ?? '—' }}</td>
                    <td class="text-center">{{ entity.tenant?.name ?? '—' }}</td>
                    <td class="text-center">
                        <span v-if="entity.is_office_enabled" class="badge text-bg-primary me-1">Office</span>
                        <span v-if="entity.is_counter_enabled" class="badge text-bg-info">Counter</span>
                    </td>
                    <td class="text-center">{{ entity.is_active ? 'Sí' : 'No' }}</td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="entities"></PaginatorLinks>
    </Layout>
</template>
