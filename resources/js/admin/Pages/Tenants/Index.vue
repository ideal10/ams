<script setup>
import { computed, ref } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import Layout from '@/admin/Layouts/Default.vue';
import NavButtons from '@/shared/Components/NavButtons.vue';
import Filters from '@/shared/Components/Filters.vue';
import Table from '@/shared/Components/Table.vue';
import Pagination from '@/shared/Components/Pagination.vue';

const page = usePage();
const success = computed(() => page.props.flash.success);
const search = ref('');

defineProps({
    tenants: {
        type: Array,
        required: true
    }
});
</script>

<template>
    <Layout title="Tenants">
        <ToastSuccess v-if="success" :message="success.message" link="Ir al Tenant" :link-href="success.tenant_url"></ToastSuccess>

        <div class="p-4">
            <h2>Tenants</h2>

            <hr>

            <NavButtons enable-create enable-search
                @create="router.get(route('admin.tenants.create'))"
                @search="router.get(route('admin.tenants.index', { search }))"
            ></NavButtons>

            <Filters enable-search v-model:search="search"></Filters>

            <Table :headers="['UUID', 'Dominio Principal', 'Nombre']" :elements="tenants.data">
                <template #rows>
                    <tr v-for="tenant in tenants.data" :key="tenant.id" @dblclick="router.get(route('admin.tenants.edit', tenant.id))">
                        <td>{{ tenant.id }}</td>
                        <td>{{ tenant.domains[0]?.domain ?? 'Sin dominio' }}</td>
                        <td>{{ tenant.nombre }}</td>
                    </tr>
                </template>
            </Table>

            <Pagination :paginator="tenants"></Pagination>
        </div>
    </Layout>
</template>
