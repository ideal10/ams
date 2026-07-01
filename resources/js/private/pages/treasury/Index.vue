<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { index as accountStatementsIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController';
</script>

<template>
    <Layout title="Tesorería">
        <div class="px-3">
            <div class="list-group">
                <Link class="list-group-item list-group-item-action" :href="propertiesIndex().url">
                    Predios
                </Link>
                <Link class="list-group-item list-group-item-action" :href="accountStatementsIndex().url">
                    Estados de cuenta predial
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.property_tax.index')">
                    Impuesto predial
                </Link>
            </div>
        </div>
    </Layout>
</template>
