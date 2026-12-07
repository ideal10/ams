<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BrandBar from '@/counter/components/BrandBar.vue';
import NavbarItems from '@/counter/components/NavbarItems.vue';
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
    { href: homeIndex(), label: 'Inicio', icon: 'house-door', routeName: 'counter.home' },
    {
        href: propertyTaxIndex(),
        label: 'Impuesto Predial',
        icon: 'journals',
        routeName: 'counter.property-tax.index',
        children: [
            {
                href: legalNotificationsIndex(),
                label: 'Notificaciones Jurídicas',
                icon: 'envelope-paper',
                routeName: 'counter.legal-notifications.index',
            },
        ],
    },
    { href: helpIndex(), label: 'Ayuda', icon: 'life-preserver', routeName: 'counter.help.index' },
];

const userInitial = (user?.name ?? '?').trim().charAt(0).toUpperCase();
</script>

<template>
    <BrandBar
        :title="entity.name"
        subtitle="Portal de servicios"
        :href="homeIndex()"
        icon="buildings-fill"
    >
        <div class="d-none d-lg-flex flex-grow-1 mx-4 align-self-stretch align-items-stretch">
            <NavbarItems :items="navbarItems" />
        </div>

        <div class="d-flex align-items-center gap-2">
            <div v-if="user" class="dropdown">
                <a
                    href="#"
                    class="user-chip text-decoration-none dropdown-toggle"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                >
                    <span class="user-chip-avatar">{{ userInitial }}</span>
                    <span class="d-none d-md-inline text-truncate" style="max-width: 10rem;">{{ user.name }}</span>
                </a>

                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li>
                        <div class="px-3 py-2">
                            <div class="fw-semibold text-dark">{{ user.name }}</div>
                            <div class="text-muted small text-truncate">{{ user.email }}</div>
                        </div>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a href="#" class="dropdown-item">
                            <i class="bi bi-gear me-2"></i>Configuración
                        </a>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <Link method="post" :href="logout()" class="dropdown-item text-danger">
                            <i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión
                        </Link>
                    </li>
                </ul>
            </div>

            <template v-else>
                <Link :href="loginCreate()" class="btn btn-neutral d-none d-sm-inline-flex">
                    Iniciar sesión
                </Link>
                <Link :href="registerCreate()" class="btn btn-compact-emerald">
                    Registrarse
                </Link>
            </template>

            <button
                class="btn btn-neutral d-lg-none ms-1"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mobileNav"
                aria-expanded="false"
                aria-controls="mobileNav"
            >
                <i class="bi bi-list"></i>
            </button>
        </div>

        <template #below>
            <div id="mobileNav" class="collapse d-lg-none pb-2">
                <NavbarItems :items="navbarItems" stacked />
            </div>
        </template>
    </BrandBar>
</template>
