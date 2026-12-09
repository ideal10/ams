<script setup lang="ts">
import { ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Tenant } from '@/shared/types/models/Tenant';
import { create, edit } from '@/actions/App/Admin/Http/Controllers/TenantController';
import { index as propertyHealth } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';

defineProps<{ tenants: LengthAwarePaginator<Tenant> }>();

const filters = ref({
    search: new URLSearchParams(window.location.search).get('search') ?? null,
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout title="Tenants">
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

        <Table :headers="['ULID', 'Name', 'Entity', 'Department', 'First Domain', 'Created At', 'Updated At', 'Tools']">
            <template #rows>
                <tr v-for="tenant in tenants.data" :key="tenant.id" @dblclick="router.get(edit(tenant))">
                    <td class="text-center">{{ tenant.id }}</td>
                    <td class="text-center">{{ tenant.name }}</td>
                    <td class="text-center">{{ tenant.entity }}</td>
                    <td class="text-center">{{ tenant.department }}</td>
                    <td class="text-center">{{ tenant.domains[0]?.domain || 'No domains' }}</td>
                    <td class="text-center">{{ $print.dates.timestamp(tenant.created_at) }}</td>
                    <td class="text-center">{{ $print.dates.timestamp(tenant.updated_at) }}</td>
                    <td class="text-center"><Link :href="propertyHealth(tenant.id!)">Property data health</Link></td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="tenants"></PaginatorLinks>
    </Layout>
</template>
