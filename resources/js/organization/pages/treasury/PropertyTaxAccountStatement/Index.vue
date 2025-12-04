<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';

const routePrefix = 'org.treasury';
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.properties.index', { to_route: routePrefix + '.properties.account_statements.create' }))"
            ></ActionButtons>
        </template>
    </Layout>
</template>
