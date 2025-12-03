<script setup lang="ts">
import { ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { SharedPageProps } from '@/shared/Types/SharedPageProps';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { Tenant } from '@/admin/types/Tenant';
import { watch } from 'vue';

defineProps<{ tenants: LengthAwarePaginator<Tenant> }>();

const { props: { flash: { success } } } = usePage<SharedPageProps>();

const filters = ref({
    search: route().queryParams.search || null,
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout title="Tenants">
        <template #actions>
            <ActionButtons enable-create disable-new-window disable-duplicate-window disable-go-back
                @create="router.get(route('admin.tenants.create'))"
            ></ActionButtons>
        </template>

        <div id="filters" class="mb-3 row p-1">
            <div class="col">
                <label class="col-form-label-sm" for="filter-search">Buscar</label>
                <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
            </div>
        </div>

        <Table :headers="['Id', 'Name', 'Entity', 'Department', 'First Domain', 'Created At', 'Updated At']">
            <template #rows>
                <tr v-for="tenant in tenants.data" :key="tenant.id" @dblclick="router.get(route('admin.tenants.edit', tenant.id))">
                    <td class="text-center">{{ tenant.id }}</td>
                    <td class="text-center">{{ tenant.name }}</td>
                    <td class="text-center">{{ tenant.entity }}</td>
                    <td class="text-center">{{ tenant.department }}</td>
                    <td class="text-center">{{ tenant.domains[0]?.domain || 'No domains' }}</td>
                    <td class="text-center">{{ $print.dates.timestamp(tenant.created_at) }}</td>
                    <td class="text-center">{{ $print.dates.timestamp(tenant.updated_at) }}</td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="tenants"></PaginatorLinks>
    </Layout>
</template>
