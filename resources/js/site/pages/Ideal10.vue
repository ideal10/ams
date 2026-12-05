<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CatalogIcon from '@/site/components/CatalogIcon.vue';
import ProductMockup from '@/site/components/ProductMockup.vue';
import Seo from '@/site/components/Seo.vue';
import ArrowRightIcon from '@/site/components/icons/ArrowRightIcon.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';
import type { SiteProductModule } from '@/site/types/SitePageProps';
import { contact } from '@/routes/site';
import { index as interestLinks } from '@/routes/site/interest-links';
import { show as productModule } from '@/routes/site/product-modules';

defineProps<{ productModules: SiteProductModule[] }>();

const features = [
    { kicker: 'Nube', name: 'Acceso web', body: 'Operación desde navegador, sin depender de instalaciones locales complejas.', path: 'M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z' },
    { kicker: 'Integración', name: 'Procesos conectados', body: 'Componentes financieros, administrativos, contractuales y de planeación bajo una misma lógica.', path: 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1' },
    { kicker: 'Soporte', name: 'Acompañamiento técnico', body: 'Capacitación, mantenimiento y adaptación a necesidades operativas y normativas.', path: 'M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z' },
];
</script>

<template>
    <Seo title="Ideal.10" />

    <SiteLayout>
        <!-- HERO ------------------------------------------------------------------ -->
        <section class="section-hero">
            <div class="container-page grid gap-12 lg:grid-cols-[.9fr_1.1fr] lg:items-center">
                <div>
                    <p class="kicker">IDEAL.10</p>
                    <h1 class="heading-page">Software ERP para gestionar procesos estratégicos de entidades públicas.</h1>
                    <p class="mt-6 text-lg leading-8 text-slate-600 dark:text-slate-300">IDEAL.10 integra información administrativa y financiera para responder a necesidades de operación, control, informes y cumplimiento normativo en entidades territoriales.</p>
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        <Link :href="contact()" class="btn-primary">Solicitar información <ArrowRightIcon /></Link>
                        <Link :href="interestLinks()" class="btn-secondary">Recursos de apoyo</Link>
                    </div>
                </div>
                <ProductMockup />
            </div>
        </section>

        <!-- FEATURE BAND: mint and white like the software itself (its section bars
             and panels), not a solid brand-green block. ------------------------- -->
        <section class="border-y border-emerald-100 bg-emerald-50 py-14 dark:border-slate-800 dark:bg-slate-900">
            <div class="container-page">
                <div class="grid gap-6 md:grid-cols-3" data-reveal-stagger>
                    <div v-for="feature in features" :key="feature.name" class="card">
                        <div class="icon-tile mb-4 h-12 w-12">
                            <svg class="h-6 w-6" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" :d="feature.path"/></svg>
                        </div>
                        <p class="kicker">{{ feature.kicker }}</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900 dark:text-white">{{ feature.name }}</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ feature.body }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- COMPONENTS GRID ----------------------------------------------------- -->
        <section class="section">
            <div class="container-page">
                <div class="max-w-3xl">
                    <p class="kicker">Componentes</p>
                    <h2 class="heading-section">Módulos para el ciclo administrativo territorial.</h2>
                    <p class="lead">El sistema agrupa procesos que normalmente exigen trazabilidad, reportes, consistencia contable y respuesta oportuna ante entes de control.</p>
                </div>

                <div class="mt-10 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3" data-reveal-stagger>
                    <Link v-for="c in productModules" :key="c.slug" :href="productModule(c)" :class="['card-interactive group', c.wide ? 'sm:col-span-2 lg:col-span-2' : '']">
                        <div class="icon-tile icon-tile-hover mb-4 h-11 w-11 dark:group-hover:bg-emerald-600 dark:group-hover:text-white">
                            <CatalogIcon :svg="c.iconSvg" />
                        </div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ c.name }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ c.body }}</p>
                        <span class="link-arrow mt-4">Leer más <ArrowRightIcon class="h-3.5 w-3.5" /></span>
                    </Link>
                </div>
            </div>
        </section>
    </SiteLayout>
</template>
