<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Seo from '@/site/components/Seo.vue';
import ArrowRightIcon from '@/site/components/icons/ArrowRightIcon.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';
import { home } from '@/routes/site';

// The Site's error page (see bootstrap/app.php). Only 404 for now.
withDefaults(defineProps<{ status?: number }>(), { status: 404 });
</script>

<template>
    <Seo title="Página no encontrada" />

    <SiteLayout>
        <section class="flex min-h-[60vh] items-center justify-center bg-white px-4 py-20 pt-28 dark:bg-slate-950">
            <div class="text-center">
                <p class="kicker">Error {{ status }}</p>
                <h1 class="mt-4 text-8xl font-extrabold text-slate-900 dark:text-white">{{ status }}</h1>
                <p class="mt-4 text-2xl font-semibold text-slate-700 dark:text-slate-200">Página no encontrada.</p>
                <p class="mt-3 text-base text-slate-500 dark:text-slate-400">Lo sentimos, no pudimos encontrar lo que buscabas.</p>
                <Link :href="home()" class="btn-primary mt-8">Volver al inicio <ArrowRightIcon /></Link>
            </div>
        </section>
    </SiteLayout>
</template>
