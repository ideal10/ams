<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PropertyComponent from '@/organization/pages/treasury/properties/pieces/PropertyComponent.vue';
import type { Property } from '@/organization/types/treasury/Property';
import type { PropertyRecord } from '@/organization/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/organization/types/treasury/PropertyOwner';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const routePrefix = 'org.treasury.properties';

defineProps<{
    property: Property,
    records: LengthAwarePaginator<PropertyRecord>,
    owners: LengthAwarePaginator<PropertyOwner>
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
