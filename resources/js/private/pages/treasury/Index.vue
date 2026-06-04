<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
</script>

<template>
    <Layout title="Tesorería">
        <div class="px-3">
            <div class="list-group">
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.properties.index')">
                    Predios
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.account_statements.index')">
                    Estados de cuenta predial
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.property_tax.index')">
                    Impuesto predial
                </Link>
            </div>
        </div>
    </Layout>
</template>
