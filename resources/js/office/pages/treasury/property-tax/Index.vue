<script setup lang="ts">
import { UiList } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import { index as propertyTypesIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTypeController';
import { index as interestRatesIndex } from '@/actions/App/Office/Http/Controllers/Treasury/InterestRateController';
import { index as interestDiscountsIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InterestDiscountController';
import { index as incentiveDiscountsIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController';
import { index as statutesIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/StatuteController';
import { index as conceptsIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptController';

const items = [
    { label: 'Tipos de predio', href: propertyTypesIndex().url },
    { label: 'Tasas de interés', href: interestRatesIndex().url },
    { label: 'Descuentos de intereses', href: interestDiscountsIndex().url },
    { label: 'Descuentos incentivo', href: incentiveDiscountsIndex().url },
    { label: 'Estatutos prediales', href: statutesIndex().url },
    { label: 'Tarifas prediales', href: conceptsIndex().url },
];
</script>

<template>
    <Layout title="Impuesto Predial">
        <UiList :items="items"></UiList>
    </Layout>
</template>
