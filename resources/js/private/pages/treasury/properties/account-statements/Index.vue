<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';

const createRoutePrefix = 'private.treasury.properties.account_statements';
</script>

<template>
    <Layout title="Estados de Cuenta Predial">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(propertiesIndex({ to_route: createRoutePrefix + '.create' }).url)"
            ></ActionButtons>
        </template>
    </Layout>
</template>
