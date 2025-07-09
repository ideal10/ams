<script setup lang="ts">
import { ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Layout from '@/admin/Layouts/Default.vue';
import NavButtons from '@/shared/Components/ActionButtons.vue';
import Filters from '@/shared/Components/Filters.vue';
import Table from '@/shared/Components/Table.vue';
import LengthAwarePaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { SharedPageProps } from '@/shared/Types/SharedPageProps';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { Tenant } from '@/admin/Types/Tenancy';

defineProps<{ tenants: LengthAwarePaginator<Tenant> }>();

const { props: { flash: { success } } } = usePage<SharedPageProps>();
const search = ref('');
</script>

<template>
    <Layout title="Tenants">
        <NavButtons enable-create enable-search
            @create="router.get(route('admin.tenants.create'))"
            @search="router.reload({ data: { search } })"
        ></NavButtons>

        <Filters enable-search v-model:search="search"></Filters>

        <Table :headers="['Id', 'Nombre', 'Dominios']">
            <template #rows>
                <tr v-for="tenant in tenants.data" :key="tenant.id" @dblclick="router.get(route('admin.tenants.edit', tenant.id))">
                    <td>{{ tenant.id }}</td>
                    <td>{{ tenant.name }}</td>
                    <td>{{ tenant.domains?.length > 0 ? tenant.domains.map(d => d.domain).join(', ') : 'Sin dominios' }}</td>
                </tr>
            </template>
        </Table>

        <LengthAwarePaginatorLinks :paginator="tenants"></LengthAwarePaginatorLinks>
    </Layout>
</template>
