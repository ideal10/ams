<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import PinIcon from '@/shared/ideal10/icons/PinIcon.vue';
import WhatsappIcon from '@/shared/ideal10/icons/WhatsappIcon.vue';
import type { SitePageProps } from '@/site/types/SitePageProps';
import { home, privacyPolicy } from '@/routes/site';

const page = usePage<SitePageProps>();
const year = new Date().getFullYear();
</script>

<template>
    <footer>
        <!-- Main footer. -->
        <div class="bg-emerald-900">
            <div class="container-page w-full py-12 lg:py-14">
                <div class="grid gap-10 lg:grid-cols-[1.6fr_1fr_1fr]">
                    <div>
                        <Link :href="home()" class="mb-5 flex items-center" aria-label="Inicio">
                            <img src="/assets/img/logo/ideal10-horizontal-blanco.svg" alt="IDEAL.10" class="h-10 w-auto">
                        </Link>
                        <p class="max-w-xs text-sm leading-7 text-emerald-200">Soluciones administrativas, financieras y de soporte para entidades públicas territoriales de Colombia.</p>
                    </div>

                    <div>
                        <h2 class="mb-5 flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-emerald-400">
                            <PinIcon class="h-3.5 w-3.5" />
                            Ubicación
                        </h2>
                        <ul class="space-y-3 text-sm text-emerald-200">
                            <li class="text-emerald-400">Villavicencio, Meta</li>
                        </ul>
                    </div>

                    <div>
                        <h2 class="mb-5 flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-emerald-400">
                            <WhatsappIcon class="h-3.5 w-3.5" />
                            Teléfonos de contacto
                        </h2>
                        <ul class="space-y-3 text-sm text-emerald-200">
                            <li v-for="phone in page.props.supportPhones" :key="phone.id"><a :href="phone.href" class="transition hover:text-white">{{ phone.number }}</a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="border-t border-emerald-800">
                <div class="container-page flex flex-wrap items-center justify-between gap-3 py-5">
                    <span class="text-sm text-emerald-500">© {{ year }} <a href="https://ideal-10.com" class="text-emerald-400 transition hover:text-white">Ideal S.A.S</a>. Todos los derechos reservados.</span>
                    <Link v-if="page.props.hasPrivacyPolicy" :href="privacyPolicy()" class="text-sm text-emerald-400 transition hover:text-white">Política de tratamiento de datos</Link>
                </div>
            </div>
        </div>
    </footer>
</template>
