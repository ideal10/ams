<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ClientLogo from '@/site/components/ClientLogo.vue';
import IntegrationDiagram from '@/site/components/IntegrationDiagram.vue';
import Seo from '@/site/components/Seo.vue';
import ServiceCard from '@/site/components/ServiceCard.vue';
import ArrowRightIcon from '@/site/components/icons/ArrowRightIcon.vue';
import CheckIcon from '@/site/components/icons/CheckIcon.vue';
import PhoneIcon from '@/site/components/icons/PhoneIcon.vue';
import PinIcon from '@/site/components/icons/PinIcon.vue';
import WhatsappIcon from '@/site/components/icons/WhatsappIcon.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';
import type { DiagramLayout, SiteClient, SitePhone, SiteProductModule } from '@/site/types/SitePageProps';
import { about, contact, ideal10 } from '@/routes/site';
import { index as interestLinks } from '@/routes/site/interest-links';

interface Service {
    id: number;
    name: string;
    description: string | null;
    iconSvg: string;
}

const props = defineProps<{
    services: Service[];
    clients: SiteClient[];
    clientCount: number;
    phones: SitePhone[];
    productModules: SiteProductModule[];
    diagram: DiagramLayout;
}>();

const features = ['Acceso web, sin instalaciones', 'Soporte técnico cercano', 'Cumplimiento normativo'];

const stats = computed(() => [
    { value: `${props.clientCount}+`, label: 'Entidades atendidas' },
    { value: '14', label: `Módulos en ${props.productModules.length} componentes` },
    { value: '2012', prefix: 'Desde', label: 'Con entidades públicas' },
]);

const chat = computed(() => props.phones.find((p) => p.isWhatsapp));
</script>

<template>
    <Seo title="Inicio" />

    <SiteLayout>
        <!-- HERO ------------------------------------------------------------------ -->
        <section class="relative overflow-hidden bg-white pt-28 pb-10 lg:pt-32 lg:pb-16 dark:bg-slate-950">
            <div class="blob-float pointer-events-none absolute -top-32 right-0 h-[600px] w-[600px] rounded-full bg-emerald-50 opacity-80 blur-3xl dark:opacity-10"></div>
            <div class="blob-float-slow pointer-events-none absolute top-12 right-1/3 h-72 w-72 rounded-full bg-emerald-100 opacity-40 blur-2xl dark:opacity-5"></div>
            <div class="blob-float-slow pointer-events-none absolute -bottom-24 -left-24 h-96 w-96 rounded-full bg-emerald-100 opacity-50 blur-3xl dark:opacity-5"></div>

            <div class="container-page relative grid gap-12 lg:grid-cols-[1.05fr_.95fr] lg:items-center">
                <div class="max-w-2xl">
                    <div class="mb-6 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:ring-emerald-800">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                        </span>
                        ERP en la nube para entidades públicas
                    </div>

                    <h1 class="text-2xl font-extrabold leading-tight tracking-tight text-slate-900 dark:text-white sm:text-3xl lg:text-4xl">
                        IDEAL.10 organiza la gestión <span class="text-emerald-600 dark:text-emerald-400">administrativa</span> y financiera territorial.
                    </h1>
                    <p class="mt-5 max-w-xl text-base leading-7 text-slate-600 dark:text-slate-300">Una plataforma para apoyar presupuesto, contabilidad, tesorería, contratación, planeación e informes a entes de control con acompañamiento técnico cercano.</p>

                    <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                        <Link :href="ideal10()" class="btn-primary">Conocer IDEAL.10 <ArrowRightIcon /></Link>
                        <Link :href="interestLinks()" class="btn-secondary">Ver enlaces de interés</Link>
                    </div>

                    <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm text-slate-500 dark:text-slate-400">
                        <span v-for="feature in features" :key="feature" class="flex items-center gap-2"><CheckIcon />{{ feature }}</span>
                    </div>
                </div>

                <IntegrationDiagram :components="productModules" :layout="diagram" />
            </div>
        </section>

        <!-- STATS ----------------------------------------------------------------- -->
        <section class="bg-emerald-50 py-12 dark:bg-emerald-950/30">
            <div class="container-page">
                <div class="grid grid-cols-3 gap-4 text-center sm:gap-8">
                    <div v-for="stat in stats" :key="stat.label">
                        <p class="text-3xl font-extrabold text-emerald-700 sm:text-4xl dark:text-emerald-400"><span v-if="stat.prefix" class="block text-sm font-bold sm:mr-1.5 sm:inline sm:text-lg">{{ stat.prefix }}</span>{{ stat.value }}</p>
                        <p class="mt-2 text-sm font-medium text-emerald-600 dark:text-emerald-500">{{ stat.label }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- SERVICES -------------------------------------------------------------- -->
        <section id="servicios" class="section">
            <div class="container-page">
                <div class="max-w-2xl">
                    <p class="kicker">Servicios</p>
                    <h2 class="heading-section">Soporte tecnológico para instituciones que responden por recursos públicos.</h2>
                    <p class="lead">IDEAL S.A.S combina software, soporte operativo y conocimiento de procesos administrativos públicos para reducir fricción en el trabajo diario.</p>
                </div>
                <div class="mt-12 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3" data-reveal-stagger>
                    <ServiceCard v-for="service in services" :key="service.id" :name="service.name" :description="service.description" :svg="service.iconSvg" />
                </div>
            </div>
        </section>

        <!-- CLIENTS --------------------------------------------------------------- -->
        <section id="clientes" class="section-alt">
            <div class="container-page">
                <div class="grid gap-12 lg:grid-cols-[.85fr_1.15fr] lg:items-center">
                    <div>
                        <p class="kicker">Clientes</p>
                        <h2 class="heading-section">Entidades que confían sus procesos a IDEAL.10</h2>
                        <p class="lead">Municipios y entidades territoriales que requieren continuidad, trazabilidad y soporte para sus obligaciones administrativas.</p>
                        <Link :href="about()" class="link-arrow mt-6">Conocer nuestra empresa <ArrowRightIcon /></Link>
                    </div>
                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-2 xl:grid-cols-3" data-reveal-stagger>
                        <ClientLogo v-for="client in clients" :key="client.id" :name="client.name" :img="client.img" />
                    </div>
                </div>
            </div>
        </section>

        <!-- CONTACT: the site's own mint-and-white language (no gradients or
             decorative shapes), with a clear main action and the real numbers from
             the admin panel. -------------------------------------------------------- -->
        <section class="section">
            <div class="container-page">
                <div class="grid gap-10 rounded-3xl border border-emerald-100 bg-emerald-50/70 p-6 sm:p-10 lg:grid-cols-[1.15fr_.85fr] lg:items-center lg:gap-14 lg:p-14 dark:border-slate-800 dark:bg-slate-900">
                    <div>
                        <h2 class="heading-section">Atención desde Villavicencio para entidades territoriales.</h2>
                        <p class="mt-4 max-w-xl text-base leading-7 text-slate-600 dark:text-slate-300">Nuestro equipo atiende requerimientos de soporte, capacitación y acompañamiento desde Villavicencio, Meta.</p>
                        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                            <a v-if="chat" :href="chat.href" target="_blank" rel="noopener nofollow" class="btn-primary"><WhatsappIcon class="h-5 w-5" /> Escríbenos por WhatsApp</a>
                            <Link :href="contact()" class="btn-secondary">Ir al formulario <ArrowRightIcon /></Link>
                        </div>
                    </div>

                    <ul class="divide-y divide-slate-100 rounded-2xl bg-white shadow-sm ring-1 ring-emerald-100 dark:divide-slate-800 dark:bg-slate-950 dark:ring-slate-800">
                        <li v-for="phone in phones" :key="phone.id">
                            <a :href="phone.href" :target="phone.isWhatsapp ? '_blank' : undefined" :rel="phone.isWhatsapp ? 'noopener nofollow' : undefined"
                               class="group flex items-center gap-4 p-5 transition hover:bg-emerald-50/60 dark:hover:bg-slate-900">
                                <span class="icon-tile icon-tile-hover size-11 group-hover:bg-emerald-600 group-hover:text-white">
                                    <WhatsappIcon v-if="phone.isWhatsapp" class="h-5 w-5" />
                                    <PhoneIcon v-else class="h-5 w-5" />
                                </span>
                                <span>
                                    <span class="block text-xs font-medium text-slate-500 dark:text-slate-400">{{ phone.label }}</span>
                                    <span class="block text-lg font-bold text-slate-900 dark:text-white">{{ phone.number }}</span>
                                </span>
                                <ArrowRightIcon class="ml-auto h-4 w-4 text-slate-300 transition group-hover:translate-x-1 group-hover:text-emerald-600" />
                            </a>
                        </li>
                        <li class="flex items-center gap-4 p-5">
                            <span class="icon-tile size-11"><PinIcon class="h-5 w-5" /></span>
                            <span>
                                <span class="block text-xs font-medium text-slate-500 dark:text-slate-400">Ubicación</span>
                                <span class="block text-lg font-bold text-slate-900 dark:text-white">Villavicencio, Meta</span>
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </section>
    </SiteLayout>
</template>
