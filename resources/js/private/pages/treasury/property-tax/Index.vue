<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import { index as propertyTypesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTypeController';
import { index as interestRatesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/InterestRateController';
import { index as interestDiscountsIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController';
import { index as incentiveDiscountsIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController';
import { index as statutesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/StatuteController';
import { index as rateSettingsIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController';
</script>

<template>
    <Layout title="Impuesto Predial">
        <div class="px-3">
            <div class="list-group">
                <Link class="list-group-item list-group-item-action" :href="propertyTypesIndex().url">
                    Tipos de predio
                </Link>
                <Link class="list-group-item list-group-item-action" :href="interestRatesIndex().url">
                    Tasas de interés
                </Link>
                <Link class="list-group-item list-group-item-action" :href="interestDiscountsIndex().url">
                    Descuentos de intereses
                </Link>
                <Link class="list-group-item list-group-item-action" :href="incentiveDiscountsIndex().url">
                    Descuentos incentivo
                </Link>
                <Link class="list-group-item list-group-item-action" :href="statutesIndex().url">
                    Estatutos prediales
                </Link>
                <Link class="list-group-item list-group-item-action" :href="rateSettingsIndex().url">
                    Tarifas prediales
                </Link>
            </div>
        </div>
    </Layout>
</template>
