<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import PageContainer from '@/public/components/PageContainer.vue';
import { useTenant } from '@/shared/composables/useTenant';
import type { Tenant } from '@/shared/types/models/Tenant';
import { index as propertyTaxIndex } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';

const tenant = useTenant() as Tenant;
const title = 'Inicio';

const services = [
    {
        icon: 'journals',
        title: 'Impuesto Predial',
        description: 'Consulta predios, avalúos, vigencias pendientes y realiza pagos en línea.',
        action: 'Acceder al módulo',
        href: propertyTaxIndex(),
        available: true,
    },
    {
        icon: 'shop',
        title: 'Industria y Comercio',
        description: 'Consulta declaraciones, obligaciones vigentes y realiza pagos del impuesto ICA.',
        action: 'Próximamente',
        href: '#',
        available: false,
    },
    {
        icon: 'car-front',
        title: 'Impuesto Vehicular',
        description: 'Consulta vehículos matriculados, liquidaciones y realiza pagos en línea.',
        action: 'Próximamente',
        href: '#',
        available: false,
    },
];
</script>

<template>
    <Layout :title>
        <PageContainer>
            <div class="page-header">
                <div>
                    <div class="page-eyebrow">{{ tenant.name }}</div>
                    <h1 class="heading-page">Portal de servicios ciudadanos</h1>
                    <p class="lead-pub mt-2" style="max-width: 44rem;">
                        Consulta tus predios, revisa obligaciones y paga en línea desde un único lugar.
                    </p>
                </div>
            </div>

            <div class="mb-3 d-flex align-items-center gap-2">
                <h2 class="heading-section">Servicios disponibles</h2>
            </div>

            <div class="row g-3">
                <div v-for="service in services" :key="service.title" class="col-md-6 col-lg-4">
                    <div class="card-pub h-100 d-flex flex-column">
                        <div class="d-flex align-items-start justify-content-between mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <i :class="`bi bi-${service.icon} text-accent`" style="font-size: 1.1rem;"></i>
                                <h3 class="heading-card">{{ service.title }}</h3>
                            </div>
                            <span v-if="service.available" class="badge-emerald">
                                <span class="dot"></span>
                                Disponible
                            </span>
                            <span v-else class="badge-neutral">Próximamente</span>
                        </div>
                        <p class="text-muted-pub mb-3" style="flex: 1;">{{ service.description }}</p>
                        <Link v-if="service.available" :href="service.href" class="link-arrow">
                            {{ service.action }}
                            <i class="bi bi-arrow-right"></i>
                        </Link>
                        <span v-else class="link-arrow text-muted-pub" style="cursor: not-allowed; opacity: 0.7;">
                            {{ service.action }}
                            <i class="bi bi-lock"></i>
                        </span>
                    </div>
                </div>
            </div>

            <div class="mt-4 card-soft">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <h3 class="heading-card mb-1">¿Necesitas ayuda?</h3>
                        <p class="lead-pub mb-0">
                            Contacta a nuestra mesa de atención al ciudadano para resolver dudas sobre tus trámites.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap gap-3 text-muted-pub" style="font-size: 0.875rem;">
                        <span v-if="tenant.phone_number"><i class="bi bi-telephone me-1"></i>{{ tenant.phone_number }}</span>
                        <span v-if="tenant.email"><i class="bi bi-envelope me-1"></i>{{ tenant.email }}</span>
                    </div>
                </div>
            </div>
        </PageContainer>
    </Layout>
</template>
