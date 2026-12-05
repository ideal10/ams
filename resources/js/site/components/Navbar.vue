<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import HamburgerIcon from '@/site/components/icons/HamburgerIcon.vue';
import { login } from '@/routes/admin';
import { about, contact, home, ideal10 } from '@/routes/site';
import { index as interestLinks } from '@/routes/site/interest-links';

// The Site's pages live in code, so their menu links do too: an admin-made
// link could only lead to a page that doesn't exist. `active` lists the
// paths that highlight each link ("x/*" matches anything under x/).
const navItems = [
    { label: 'Inicio', url: home.url(), active: ['/', 'index'] },
    { label: '¿Quiénes somos?', url: about.url(), active: ['nosotros'] },
    { label: 'Ideal.10', url: ideal10.url(), active: ['ideal-10', 'componentes/*'] },
    { label: 'Enlaces de interés', url: interestLinks.url(), active: ['enlaces_de_interes', 'enlaces_de_interes/*'] },
    { label: 'Contáctanos', url: contact.url(), active: ['contacto'] },
];

// Sign-in to the Admin: a full page load, since the Admin is another bundle.
const signInUrl = login.url();

const page = usePage();

function isActive(patterns: string[]): boolean {
    const path = page.url.split(/[?#]/)[0].replace(/^\/+|\/+$/g, '') || '/';

    return patterns.some((pattern) => (pattern.endsWith('/*')
        ? path.startsWith(pattern.slice(0, -1))
        : path === pattern.replace(/^\/+(?=.)/, '')));
}

// Mobile menu (below md). Closed again on every visit.
const open = ref(false);
const stop = router.on('navigate', () => (open.value = false));
onBeforeUnmount(stop);
</script>

<template>
    <nav class="fixed start-0 top-0 z-20 w-full border-b border-emerald-100 bg-white/75 shadow-sm backdrop-blur-sm dark:border-slate-800 dark:bg-slate-950/90">
        <div class="container-page flex flex-wrap items-center justify-between py-3">
            <Link :href="home()" class="flex items-center" aria-label="Inicio">
                <!-- Plain /assets/img paths (not imported through Vite), so they are never fingerprinted. -->
                <img src="/assets/img/logo/ideal10-horizontal.svg" alt="IDEAL.10" class="h-10 w-auto dark:hidden">
                <img src="/assets/img/logo/ideal10-horizontal-blanco.svg" alt="IDEAL.10" class="hidden h-10 w-auto dark:block">
            </Link>
            <div class="flex items-center space-x-3 rtl:space-x-reverse md:order-2 md:space-x-0">
                <!-- Sign-in to the system. On phones it moves into the menu: next to the
                     logo and the hamburger it squeezes the bar onto two lines on ~360px screens.
                     A full page load: the sign-in page is part of the Admin bundle. -->
                <a :href="signInUrl" rel="nofollow" class="btn-compact-primary hidden sm:inline-flex">Acceso al sistema</a>
                <button type="button" class="ml-3 inline-flex h-10 w-10 items-center justify-center rounded-lg p-2 text-sm text-slate-600 hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-200 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus:ring-slate-600 md:hidden" aria-controls="navbar-sticky" :aria-expanded="open ? 'true' : 'false'" @click="open = !open">
                    <span class="sr-only">Abrir menú principal</span>
                    <HamburgerIcon />
                </button>
            </div>
            <div :class="[open ? '' : 'hidden', 'w-full items-center justify-between md:order-1 md:flex md:w-auto']" id="navbar-sticky" data-no-reveal>
                <ul class="mt-4 flex flex-col rounded-xl border border-emerald-100 bg-white p-3 font-medium shadow-sm rtl:space-x-reverse dark:border-slate-800 dark:bg-slate-900 md:mt-0 md:flex-row md:space-x-1 md:border-0 md:bg-transparent md:p-0 md:shadow-none md:dark:bg-transparent">
                    <li v-for="item in navItems" :key="item.url">
                        <Link :href="item.url" :class="isActive(item.active) ? 'nav-link-active' : 'nav-link'" :aria-current="isActive(item.active) ? 'page' : undefined">{{ item.label }}</Link>
                    </li>
                    <li class="mt-2 sm:hidden">
                        <a :href="signInUrl" rel="nofollow" class="btn-primary w-full justify-center">Acceso al sistema</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</template>
