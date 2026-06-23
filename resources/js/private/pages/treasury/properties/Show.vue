<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PropertyComponent from '@/private/pages/treasury/properties/pieces/PropertyComponent.vue';
import { index } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
}>();
</script>

<template>
    <Layout :title="`Ver Predio (ID: ${property.id})`">
        <template #actions>
            <ActionButtons enable-search @search="router.get(index().url)"></ActionButtons>
        </template>

        <PropertyComponent :property :records :owners></PropertyComponent>
    </Layout>
</template>
