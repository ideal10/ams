<script setup>
import Layout from '~Layouts/Central.vue';
import Table from '~Components/Table.vue';
import ToastSuccess from '~Components/Toasts/ToastSuccess.vue';
import { computed } from 'vue';
import { usePage, router } from '@inertiajs/vue3';

const page = usePage();
const success = computed(() => page.props.flash.success);

defineProps({ app_key: String, tenants: Array });

function deleteMany(selectedElements) {
    selectedElements.forEach(async x =>
        await axios.delete(route('tenants.delete', x.id), { app_key })
    );

    router.reload();
}
</script>

<template>
    <Layout title="Tenants">
        <ToastSuccess v-if="success" :message="success.message" link="Ir al Tenant" :link-href="success.tenant_url" />

        <Table
            empty-message="No hay tenants registrados."
            :headers="['Id', 'Subdominio', 'Nombre']"
            :elements="tenants"
            allow-create allow-edit allow-delete
            @create="router.get(route('tenants.create'), { app_key })"
            @edit="x => router.get(route('tenants.edit', x), { app_key })"
            @delete="deleteMany"
        >
            <template #id="{ element }">{{ element.id }}</template>

            <template #row="{ element }">
                <th scope="row" class="px-6 py-4 font-medium text-gray-900 whitespace-nowrap dark:text-white">
                    {{ element.domains[0]?.domain ?? 'Sin dominio' }}
                </th>

                <td class="px-6 py-4">
                    {{ element.nombre }}
                </td>
            </template>
        </Table>
    </Layout>
</template>
