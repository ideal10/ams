<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import BrandBar from '@/counter/tailwind/components/BrandBar.vue';
import NavbarItems from '@/counter/tailwind/components/NavbarItems.vue';
import { useCounterUser } from '@/counter/composables/useCounterUser';
import { useEntity } from '@/shared/composables/useEntity';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';
import { index as homeIndex } from '@/actions/App/Counter/Http/Controllers/Page/HomeController';
import { index as propertyTaxIndex } from '@/actions/App/Counter/Http/Controllers/Page/PropertyTaxController';
import { index as legalNotificationsIndex } from '@/actions/App/Counter/Http/Controllers/Page/LegalNotificationController';
import { index as helpIndex } from '@/actions/App/Counter/Http/Controllers/Page/HelpController';
import { create as loginCreate, destroy as logout } from '@/actions/App/Counter/Http/Controllers/Auth/AuthenticatedSessionController';
import { create as registerCreate } from '@/actions/App/Counter/Http/Controllers/Auth/RegisteredUserController';

const user = useCounterUser();
const entity = useEntity() as CurrentEntity;

const navbarItems = [
    { href: homeIndex(), label: 'Inicio', icon: 'house-door' },
    {
        href: propertyTaxIndex(),
        label: 'Impuesto Predial',
        icon: 'journals',
        children: [
            {
                href: legalNotificationsIndex(),
                label: 'Notificaciones Jurídicas',
                icon: 'envelope-paper',
            },
        ],
    },
    { href: helpIndex(), label: 'Ayuda', icon: 'life-preserver' },
];

const userInitial = (user?.name ?? '?').trim().charAt(0).toUpperCase();

const mobileOpen = ref(false);
const userMenuOpen = ref(false);
const userMenu = useTemplateRef<HTMLElement>('userMenu');

function closeUserMenuOnOutsideClick(event: MouseEvent): void {
    if (userMenu.value && !userMenu.value.contains(event.target as Node)) {
        userMenuOpen.value = false;
    }
}

let removeNavigateListener: (() => void) | null = null;

onMounted(() => {
    document.addEventListener('click', closeUserMenuOnOutsideClick);
    removeNavigateListener = router.on('navigate', () => {
        mobileOpen.value = false;
        userMenuOpen.value = false;
    });
});

onBeforeUnmount(() => {
    document.removeEventListener('click', closeUserMenuOnOutsideClick);
    removeNavigateListener?.();
});
</script>

<template>
    <BrandBar :title="entity.name" subtitle="Portal de servicios" :href="homeIndex()" icon="buildings-fill">
        <nav class="tw:mx-4 tw:hidden tw:grow tw:lg:flex" aria-label="Principal">
            <NavbarItems :items="navbarItems" />
        </nav>

        <div class="tw:flex tw:items-center tw:gap-2">
            <div v-if="user" ref="userMenu" class="tw:relative">
                <button
                    type="button"
                    class="tw:flex tw:items-center tw:gap-2 tw:rounded-full tw:border tw:border-slate-200 tw:bg-white tw:py-1 tw:pr-3 tw:pl-1 tw:text-sm tw:font-medium tw:text-slate-700 tw:hover:bg-slate-50"
                    :aria-expanded="userMenuOpen"
                    @click="userMenuOpen = !userMenuOpen"
                >
                    <span class="tw:inline-flex tw:size-7 tw:items-center tw:justify-center tw:rounded-full tw:bg-emerald-100 tw:text-xs tw:font-bold tw:text-emerald-800">{{ userInitial }}</span>
                    <span class="tw:hidden tw:max-w-40 tw:truncate tw:md:inline">{{ user.name }}</span>
                    <i class="bi bi-chevron-down tw:text-xs tw:text-slate-400"></i>
                </button>

                <div
                    v-show="userMenuOpen"
                    class="tw:absolute tw:right-0 tw:z-50 tw:mt-2 tw:w-60 tw:rounded-xl tw:border tw:border-slate-200 tw:bg-white tw:p-1.5 tw:shadow-lg"
                >
                    <div class="tw:px-3 tw:py-2">
                        <div class="tw:font-semibold tw:text-slate-900">{{ user.name }}</div>
                        <div class="tw:truncate tw:text-xs tw:text-slate-500">{{ user.email }}</div>
                    </div>
                    <hr class="tw:my-1 tw:border-slate-100">
                    <a href="#" class="tw:flex tw:items-center tw:gap-2 tw:rounded-lg tw:px-3 tw:py-2 tw:text-sm tw:text-slate-700 tw:hover:bg-slate-50">
                        <i class="bi bi-gear"></i>Configuración
                    </a>
                    <hr class="tw:my-1 tw:border-slate-100">
                    <Link
                        method="post"
                        as="button"
                        :href="logout()"
                        class="tw:flex tw:w-full tw:items-center tw:gap-2 tw:rounded-lg tw:px-3 tw:py-2 tw:text-left tw:text-sm tw:text-red-600 tw:hover:bg-red-50"
                    >
                        <i class="bi bi-box-arrow-right"></i>Cerrar sesión
                    </Link>
                </div>
            </div>

            <template v-else>
                <Link :href="loginCreate()" class="ct-btn ct-btn-neutral tw:hidden tw:sm:inline-flex">Iniciar sesión</Link>
                <Link :href="registerCreate()" class="ct-btn ct-btn-primary">Registrarse</Link>
            </template>

            <button
                type="button"
                class="ct-btn ct-btn-neutral tw:px-3 tw:lg:hidden"
                aria-controls="counter-mobile-nav"
                :aria-expanded="mobileOpen"
                aria-label="Menú"
                @click="mobileOpen = !mobileOpen"
            >
                <i class="bi" :class="mobileOpen ? 'bi-x-lg' : 'bi-list'"></i>
            </button>
        </div>

        <template #below>
            <nav v-show="mobileOpen" id="counter-mobile-nav" class="tw:pb-3 tw:lg:hidden" aria-label="Principal">
                <NavbarItems :items="navbarItems" stacked />
            </nav>
        </template>
    </BrandBar>
</template>
