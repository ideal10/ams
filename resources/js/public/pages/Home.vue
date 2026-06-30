<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import FeatureGrid from '@/public/components/FeatureGrid.vue';
import { useTenant } from '@/shared/composables/useTenant';
import { usePublicUser } from '@/public/composables/usePublicUser';
import type { Tenant } from '@/shared/types/models/Tenant';
import { index as propertyTaxIndex } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import { create as registerCreate } from '@/actions/App/Public/Http/Controllers/Auth/RegisteredUserController';

const tenant = useTenant() as Tenant;
const user = usePublicUser();
const title = 'Inicio';

const features = [
    { icon: 'lightning-charge-fill', title: 'Pagos rápidos', description: 'Liquida y paga en minutos sin filas ni desplazamientos.' },
    { icon: 'grid-1x2-fill', title: 'Todo en un lugar', description: 'Consulta predios, vigencias y propietarios desde un solo portal.' },
    { icon: 'shield-check', title: 'Seguro y confiable', description: 'Tus datos están protegidos por estándares actuales de seguridad.' },
];

const steps = [
    { number: '01', title: 'Busca tu predio', description: 'Ingresa tu matrícula inmobiliaria, cédula catastral o dirección.' },
    { number: '02', title: 'Revisa la información', description: 'Verifica avalúo, propietarios y periodos pendientes de liquidar.' },
    { number: '03', title: 'Paga en línea', description: 'Selecciona las vigencias a pagar y completa tu transacción segura.' },
];
</script>

<template>
    <Layout :title>
        <section class="hero">
            <div class="container">
                <div class="row align-items-center g-5">
                    <div class="col-lg-7">
                        <span class="badge-emerald mb-3">
                            <span class="dot"></span>
                            Portal de servicios en línea
                        </span>
                        <h1 class="heading-page mb-3">
                            Tus trámites con <span class="text-accent">{{ tenant.name }}</span>, en un clic.
                        </h1>
                        <p class="lead-pub mb-4" style="max-width: 36rem;">
                            Consulta tu predio, revisa tus obligaciones y paga en línea sin complicaciones.
                            Diseñado para que cualquier ciudadano lo use sin esfuerzo.
                        </p>

                        <div class="d-flex flex-wrap gap-2 mb-4">
                            <Link :href="propertyTaxIndex().url" class="btn btn-emerald btn-lg">
                                <i class="bi bi-search me-1"></i>
                                Consultar mi predio
                            </Link>
                            <Link v-if="!user" :href="registerCreate().url" class="btn btn-emerald-outline btn-lg">
                                Crear cuenta
                            </Link>
                        </div>

                        <div class="d-flex flex-wrap gap-3">
                            <span class="feature-check">
                                <i class="bi bi-check-circle-fill"></i>
                                Acceso 24/7
                            </span>
                            <span class="feature-check">
                                <i class="bi bi-check-circle-fill"></i>
                                Sin filas
                            </span>
                            <span class="feature-check">
                                <i class="bi bi-check-circle-fill"></i>
                                Pago seguro
                            </span>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="card-pub">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <span class="kicker mb-0">Servicio destacado</span>
                                <span class="badge-emerald">
                                    <span class="dot"></span>
                                    Disponible
                                </span>
                            </div>

                            <h3 class="heading-card mb-3">Impuesto Predial</h3>

                            <Link
                                :href="propertyTaxIndex().url"
                                class="group d-flex align-items-center gap-3 p-3 rounded-3 text-decoration-none mb-2"
                                style="background-color: var(--pub-slate-50);"
                            >
                                <span class="icon-tile icon-tile-hover">
                                    <i class="bi bi-search"></i>
                                </span>
                                <span class="flex-grow-1">
                                    <span class="d-block heading-card" style="font-size: 1rem;">Buscar predio</span>
                                    <span class="d-block text-muted-pub small">Por matrícula, cédula catastral o dirección</span>
                                </span>
                                <i class="bi bi-arrow-right text-accent"></i>
                            </Link>

                            <Link
                                :href="propertyTaxIndex().url"
                                class="group d-flex align-items-center gap-3 p-3 rounded-3 text-decoration-none"
                                style="background-color: var(--pub-slate-50);"
                            >
                                <span class="icon-tile icon-tile-hover">
                                    <i class="bi bi-credit-card-2-front"></i>
                                </span>
                                <span class="flex-grow-1">
                                    <span class="d-block heading-card" style="font-size: 1rem;">Pagar impuesto</span>
                                    <span class="d-block text-muted-pub small">Selecciona vigencias y paga en línea</span>
                                </span>
                                <i class="bi bi-arrow-right text-accent"></i>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section-alt">
            <div class="container">
                <div class="text-center mb-5" style="max-width: 38rem; margin-left: auto; margin-right: auto;">
                    <span class="kicker">¿Por qué este portal?</span>
                    <h2 class="heading-section mb-3">Diseñado para simplificar tus trámites</h2>
                    <p class="lead-pub mb-0">
                        Una experiencia clara y directa que te ayuda a cumplir con tus obligaciones tributarias sin estrés.
                    </p>
                </div>

                <FeatureGrid :features />
            </div>
        </section>

        <section class="section">
            <div class="container">
                <div class="text-center mb-5" style="max-width: 38rem; margin-left: auto; margin-right: auto;">
                    <span class="kicker">¿Cómo funciona?</span>
                    <h2 class="heading-section mb-3">Tres pasos sencillos</h2>
                    <p class="lead-pub mb-0">
                        Pagar tu impuesto predial nunca había sido tan directo.
                    </p>
                </div>

                <div class="row g-4 row-cols-1 row-cols-md-3">
                    <div v-for="step in steps" :key="step.number" class="col">
                        <div class="card-pub h-100">
                            <span class="step-number">{{ step.number }}</span>
                            <h3 class="heading-card mb-2">{{ step.title }}</h3>
                            <p class="mb-0 text-muted-pub" style="font-size: 0.95rem;">{{ step.description }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </Layout>
</template>
