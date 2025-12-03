<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import type { Property } from '@/organization/types/treasury/Property';
import type { PropertyRecord } from '@/organization/types/treasury/PropertyRecord';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import PropertyComponent from './Property.vue';

const routePrefix = 'org.treasury.properties';

defineProps<{
    property: Property,
    records: LengthAwarePaginator<PropertyRecord>,
    owners: LengthAwarePaginator<any>
}>();
</script>

<template>
    <Layout :title="`Ver Predio (ID: ${property.id})`">
        <template #actions>
            <ActionButtons enable-search
                @search="router.get(route(routePrefix + '.index'))"
            >
            </ActionButtons>
        </template>

        <PropertyComponent :property :records :owners></PropertyComponent>
    </Layout>
</template>
