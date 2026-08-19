<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PropertyComponent from '@/private/pages/treasury/properties/pieces/PropertyComponent.vue';
import { index, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';
import type { PropertyTaxInvoice } from '@/private/types/treasury/PropertyTaxInvoice';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const { property } = defineProps<{
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
    invoices: LengthAwarePaginator<PropertyTaxInvoice>;
}>();
</script>

<template>
    <Layout :title="`Ver Predio (ID: ${property.id})`">
        <template #actions>
            <ActionButtons enable-search @search="router.get(index())">
                <a :href="download(property).url" class="btn btn-outline-primary btn-sm">
                    Descargar PDF
                </a>
            </ActionButtons>
        </template>

        <PropertyComponent :property :records :owners :invoices></PropertyComponent>
    </Layout>
</template>
