<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { index as accountStatementsIndex } from '@/routes/private/treasury/account_statements/index';
import { index as propertyTaxIndex } from '@/routes/private/treasury/property_tax';
</script>

<template>
    <Layout title="Tesorería">
        <div class="px-3">
            <div class="list-group">
                <Link class="list-group-item list-group-item-action" :href="propertiesIndex()">
                    Predios
                </Link>
                <Link class="list-group-item list-group-item-action" :href="accountStatementsIndex()">
                    Estados de cuenta predial
                </Link>
                <Link class="list-group-item list-group-item-action" :href="propertyTaxIndex()">
                    Impuesto predial
                </Link>
            </div>
        </div>
    </Layout>
</template>
