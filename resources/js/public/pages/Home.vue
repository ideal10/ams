<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import { useTenant } from '@/shared/composables/useTenant';
import type { Tenant } from '@/shared/types/models/Tenant';
import type { RouteDefinition } from '@/wayfinder';
import { index as propertyTaxIndex } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import { index as legalNotificationsIndex } from '@/actions/App/Public/Http/Controllers/Page/LegalNotificationController';

const tenant = useTenant() as Tenant;
const title = 'Inicio';

type ServiceAction = {
    icon: string;
    label: string;
    description: string;
    href: RouteDefinition<'get'>;
};

type Service = {
    icon: string;
    title: string;
    description: string;
    available: boolean;
    actions?: ServiceAction[];
    upcomingItems?: string[];
};

const services: Service[] = [
    {
        icon: 'journals',
        title: 'Impuesto Predial',
        description: 'Consulta predios, avalúos, vigencias pendientes y realiza pagos en línea.',
        available: true,
        actions: [
            {
                icon: 'search',
                label: 'Consultar y pagar predios',
                description: 'Busca tu predio por matrícula inmobiliaria, cédula catastral o dirección, revisa el estado de cuenta y realiza el pago en línea.',
                href: propertyTaxIndex(),
            },
            {
                icon: 'envelope-paper',
                label: 'Notificaciones jurídicas',
                description: 'Consulta y descarga los actos administrativos publicados por la entidad para el cobro de vigencias vencidas.',
                href: legalNotificationsIndex(),
            },
        ],
    },
    {
        icon: 'shop',
        title: 'Industria y Comercio',
        description: 'Consulta declaraciones, obligaciones vigentes y realiza pagos del impuesto ICA.',
        available: false,
        upcomingItems: [
            'Consulta de declaraciones y obligaciones vigentes del impuesto ICA.',
            'Pago electrónico del impuesto ICA.',
        ],
    },
    {
        icon: 'car-front',
        title: 'Impuesto Vehicular',
        description: 'Consulta vehículos matriculados, liquidaciones y realiza pagos en línea.',
        available: false,
        upcomingItems: [
            'Consulta de vehículos matriculados y sus liquidaciones vigentes.',
            'Pago electrónico del impuesto vehicular.',
        ],
    },
];

const steps = [
    {
        num: '01',
        icon: 'search',
        title: 'Consulta',
        desc: 'Ingresa al módulo del trámite y busca por matrícula inmobiliaria, cédula catastral o dirección.',
    },
    {
        num: '02',
        icon: 'clipboard-check',
        title: 'Revisa',
        desc: 'Verifica el detalle de las obligaciones vigentes, vigencias pendientes y el valor liquidado por la entidad.',
    },
    {
        num: '03',
        icon: 'credit-card-2-front',
        title: 'Paga en línea',
        desc: 'Realiza el pago por medios electrónicos y descarga el comprobante al terminar la transacción.',
    },
];
</script>

<template>
    <Layout :title>
        <section class="home-hero">
            <div class="container">
                <div class="row align-items-center g-5">
                    <div class="col-lg-7">
                        <div class="d-flex flex-column gap-3">
                            <span class="home-hero-badge">
                                <span class="dot"></span>
                                Portal de servicios en línea
                            </span>
                            <div>
                                <h1 class="home-hero-title">
                                    {{ tenant.entity }} <br> <span class="text-accent">{{ tenant.name }}</span>
                                </h1>
                                <div class="home-hero-meta">
                                    <span><i class="bi bi-geo-alt"></i><strong>{{ tenant.department }}</strong></span>
                                </div>
                            </div>
                            <p class="home-hero-lead">
                                Consulta el estado de tus obligaciones y realiza el pago de tus trámites municipales
                                desde un solo lugar, en cualquier momento y sin desplazamientos.
                            </p>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <Link :href="propertyTaxIndex()" class="btn btn-emerald d-inline-flex align-items-center gap-2">
                                    <i class="bi bi-journals"></i>
                                    Consultar y pagar impuesto predial
                                </Link>
                                <a href="#home-steps" class="btn home-btn-ghost d-inline-flex align-items-center gap-2">
                                    <i class="bi bi-info-circle"></i>
                                    Cómo funciona
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="home-feature-card">
                            <span class="home-feature-kicker">
                                <i class="bi bi-stars"></i>
                                Módulo destacado
                            </span>
                            <div class="home-feature-head">
                                <span class="home-feature-icon"><i class="bi bi-journals"></i></span>
                                <div class="home-feature-head-body">
                                    <span class="home-feature-title">Impuesto Predial</span>
                                    <span class="badge-emerald">
                                        <span class="dot"></span>
                                        Disponible
                                    </span>
                                </div>
                            </div>
                            <ul class="home-feature-list">
                                <li>
                                    <i class="bi bi-check-circle-fill"></i>
                                    <span>Búsqueda por matrícula inmobiliaria, cédula catastral o dirección.</span>
                                </li>
                                <li>
                                    <i class="bi bi-check-circle-fill"></i>
                                    <span>Estado de cuenta y vigencias por liquidar al instante.</span>
                                </li>
                                <li>
                                    <i class="bi bi-check-circle-fill"></i>
                                    <span>Pago electrónico con descarga inmediata del comprobante.</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="home-section">
            <div class="container">
                <div class="mb-4">
                    <div class="kicker">Servicios disponibles</div>
                    <h2 class="home-section-title mt-2">Módulos habilitados en el portal</h2>
                    <p class="home-section-lead mt-2">
                        Selecciona el trámite que deseas consultar o pagar. Nuevos módulos se irán habilitando de forma progresiva.
                    </p>
                </div>

                <div class="row g-3">
                    <div v-for="service in services" :key="service.title" class="col-md-6 col-lg-4">
                        <div class="home-service-card" :class="{ 'home-service-card-muted': !service.available }">
                            <div class="home-service-head">
                                <span class="home-service-icon">
                                    <i :class="`bi bi-${service.icon}`"></i>
                                </span>
                                <span v-if="service.available" class="badge-emerald">
                                    <span class="dot"></span>
                                    Disponible
                                </span>
                                <span v-else class="badge-neutral">Próximamente</span>
                            </div>
                            <h3 class="home-service-title">{{ service.title }}</h3>
                            <p class="home-service-desc">{{ service.description }}</p>
                            <div v-if="service.actions?.length" class="home-service-actions">
                                <Link
                                    v-for="action in service.actions"
                                    :key="action.label"
                                    :href="action.href"
                                    class="home-service-extra"
                                >
                                    <span class="home-service-extra-icon">
                                        <i :class="`bi bi-${action.icon}`"></i>
                                    </span>
                                    <span class="home-service-extra-body">
                                        <span class="home-service-extra-label">{{ action.label }}</span>
                                        <span class="home-service-extra-desc">{{ action.description }}</span>
                                    </span>
                                    <i class="bi bi-arrow-right home-service-extra-arrow"></i>
                                </Link>
                            </div>
                            <div v-else-if="service.upcomingItems?.length" class="home-service-actions">
                                <div
                                    v-for="(desc, index) in service.upcomingItems"
                                    :key="index"
                                    class="home-service-upcoming"
                                >
                                    <span class="home-service-upcoming-icon">
                                        <i class="bi bi-hourglass-split"></i>
                                    </span>
                                    <div class="home-service-upcoming-body">
                                        <span class="home-service-upcoming-title">Próximamente</span>
                                        <span class="home-service-upcoming-desc">{{ desc }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="home-steps" class="home-section home-section-alt">
            <div class="container">
                <div class="mb-4">
                    <div class="kicker">Uso del portal</div>
                    <h2 class="home-section-title mt-2">Cómo funciona</h2>
                    <p class="home-section-lead mt-2">Tres pasos para completar cualquier trámite habilitado en el portal.</p>
                </div>

                <div class="row g-3">
                    <div v-for="step in steps" :key="step.num" class="col-md-4">
                        <div class="home-step-card">
                            <span class="home-step-num">{{ step.num }}</span>
                            <span class="home-step-icon"><i :class="`bi bi-${step.icon}`"></i></span>
                            <h3 class="home-step-title">{{ step.title }}</h3>
                            <p class="home-step-desc">{{ step.desc }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="home-section">
            <div class="container">
                <div class="mb-4">
                    <div class="kicker">Atención al ciudadano</div>
                    <h2 class="home-section-title mt-2">Canales de contacto</h2>
                </div>

                <div class="home-contact-card">
                    <div class="home-contact-grid">
                        <div v-if="tenant.address" class="home-contact-item">
                            <span class="home-contact-icon"><i class="bi bi-geo-alt-fill"></i></span>
                            <div>
                                <div class="home-contact-label">Dirección</div>
                                <div class="home-contact-value">{{ tenant.address }}</div>
                            </div>
                        </div>
                        <div v-if="tenant.phone_number" class="home-contact-item">
                            <span class="home-contact-icon"><i class="bi bi-telephone-fill"></i></span>
                            <div>
                                <div class="home-contact-label">Teléfono</div>
                                <div class="home-contact-value">
                                    <a :href="`tel:${tenant.phone_number}`">{{ tenant.phone_number }}</a>
                                </div>
                            </div>
                        </div>
                        <div v-if="tenant.email" class="home-contact-item">
                            <span class="home-contact-icon"><i class="bi bi-envelope-fill"></i></span>
                            <div>
                                <div class="home-contact-label">Correo</div>
                                <div class="home-contact-value">
                                    <a :href="`mailto:${tenant.email}`">{{ tenant.email }}</a>
                                </div>
                            </div>
                        </div>
                        <div v-if="tenant.website" class="home-contact-item">
                            <span class="home-contact-icon"><i class="bi bi-globe"></i></span>
                            <div>
                                <div class="home-contact-label">Sitio web</div>
                                <div class="home-contact-value">
                                    <a :href="tenant.website" target="_blank" rel="noreferrer noopener">{{ tenant.website }}</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </Layout>
</template>
