<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PropertyComponent from '@/office/pages/treasury/properties/pieces/PropertyComponent.vue';
import { download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';
import type { PropertyTaxInvoice } from '@/office/types/treasury/PropertyTaxInvoice';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import propertiesRoutes from '@/routes/office/treasury/properties';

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
            <ActionButtons :search-href="propertiesRoutes.index().url">
                <ActionBarLink external :href="download(property).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
            </ActionButtons>
        </template>

        <PropertyComponent :property :records :owners :invoices></PropertyComponent>
    </Layout>
</template>
