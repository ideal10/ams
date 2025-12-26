<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';

const propertiesRoutePrefix = 'org.treasury.properties';
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(propertiesRoutePrefix + '.index', { to_route: propertiesRoutePrefix + '.account_statements.create' }))"
            ></ActionButtons>
        </template>
    </Layout>
</template>
