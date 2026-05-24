<script setup lang="ts">
import Layout from '@/public/layouts/Default.vue';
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
        <div class="container px-4 py-5">
            <h1 class="mb-5 text-center fw-semibold">{{ tenant.name }}</h1>

            <h2 class="pb-2 border-bottom">Un solo destino para tus impuestos</h2>

            <p>Centraliza tus obligaciones en un solo lugar. Desde impuestos prediales hasta retenciones de industria y comercio, nuestro portal te ofrece la solución integral que necesitas. Aprovecha la facilidad, ¡comienza ahora mismo!</p>

            <div class="row g-4 py-5 row-cols-1 row-cols-lg-3">
                <div v-for="feature in features" class="feature col">
                    <div class="feature-icon d-inline-flex align-items-center justify-content-center text-primary bg-gradient fs-2 mb-3">
                        <i :class="`bi bi-${feature.icon}`" style="font-size: 3rem;"></i>
                    </div>

                    <h3 class="text-body-emphasis">{{ feature.title }}</h3>

                    <p>{{ feature.description }}</p>
                </div>
            </div>
        </div>
    </Layout>
</template>
