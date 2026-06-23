<script setup lang="ts">
import Layout from '@/public/layouts/Default.vue';
import PageContainer from '@/public/components/PageContainer.vue';
import FeatureGrid from '@/public/components/FeatureGrid.vue';
import { useTenant } from '@/shared/composables/useTenant';
import type { Tenant } from '@/shared/types/models/Tenant';

const tenant = useTenant() as Tenant;
const title = 'Inicio';
const features = [
    { icon: 'coin', title: 'Pagos Rápidos', description: 'Realiza tus pagos en minutos, sin complicaciones ni demoras.' },
    { icon: 'bank', title: 'Todo en un solo lugar', description: 'Centraliza tus obligaciones: impuestos prediales, industria y comercio, y retenciones, en una plataforma fácil de usar.' },
    { icon: 'shield-shaded', title: 'Seguridad Garantizada', description: 'Protegemos tu información con las últimas medidas de seguridad. Paga con confianza.' },
];
</script>

<template>
    <Layout :title>
        <PageContainer>
            <h1 class="mb-5 text-center fw-semibold">{{ tenant.name }}</h1>

            <h2 class="pb-2 border-bottom">Un solo destino para tus impuestos</h2>

            <p>Centraliza tus obligaciones en un solo lugar. Desde impuestos prediales hasta retenciones de industria y comercio, nuestro portal te ofrece la solución integral que necesitas. Aprovecha la facilidad, ¡comienza ahora mismo!</p>

            <FeatureGrid :features />
        </PageContainer>
    </Layout>
</template>
