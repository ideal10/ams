<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
</script>

<template>
    <Layout title="Impuesto Predial">
        <div class="px-3">
            <div class="list-group">
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.property_tax_settings.property_types.index')">
                    Tipos de predio
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.interest_rates.index')">
                    Tasas de interés
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.property_tax_settings.interest_discounts.index')">
                    Descuentos de intereses
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.property_tax_settings.incentive_discounts.index')">
                    Descuentos incentivo
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.property_tax_settings.statutes.index')">
                    Estatutos prediales
                </Link>
                <Link class="list-group-item list-group-item-action" :href="route('private.treasury.property_tax_settings.rate_settings.index')">
                    Tarifas prediales
                </Link>
            </div>
        </div>
    </Layout>
</template>
