<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import NavbarItems from '@/public/components/NavbarItems.vue';
import { usePublicUser } from '@/public/composables/usePublicUser';
import { useTenant } from '@/shared/composables/useTenant';
import type { Tenant } from '@/shared/types/models/Tenant';
import { index as homeIndex } from '@/actions/App/Public/Http/Controllers/Page/HomeController';
import { index as propertyTaxIndex } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import { create as loginCreate, destroy as logout } from '@/actions/App/Public/Http/Controllers/Auth/AuthenticatedSessionController';
import { create as registerCreate } from '@/actions/App/Public/Http/Controllers/Auth/RegisteredUserController';

const user = usePublicUser();
const tenant = useTenant() as Tenant;

const navbarItems = [
    { href: homeIndex().url, label: 'Inicio', icon: 'house-door', routeName: 'public.home' },
    { href: propertyTaxIndex().url, label: 'Impuesto Predial', icon: 'journals', routeName: 'public.property-tax.index' },
];

const userInitial = (user?.name ?? '?').trim().charAt(0).toUpperCase();
</script>

<template>
    <header class="navbar-pub">
        <div class="container">
            <div class="d-flex align-items-center justify-content-between py-2">
                <Link :href="homeIndex().url" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                    <span class="brand-mark">
                        <i class="bi bi-buildings-fill"></i>
                    </span>
                    <span class="d-flex flex-column lh-1">
                        <span class="fw-bold text-dark" style="font-size: 0.95rem;">{{ tenant.name }}</span>
                        <span class="navbar-subtag d-none d-sm-inline">Portal de servicios</span>
                    </span>
                </Link>

                <div class="d-none d-lg-block flex-grow-1 mx-4">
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
                            <span class="d-none d-md-inline text-truncate" style="max-width: 9rem;">{{ user.name }}</span>
                        </a>

                        <ul class="dropdown-menu dropdown-menu-end text-small shadow-sm">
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
                                <Link method="post" :href="logout().url" class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión
                                </Link>
                            </li>
                        </ul>
                    </div>

                    <template v-else>
                        <Link :href="loginCreate().url" class="btn btn-emerald-outline d-none d-sm-inline-flex">
                            Iniciar sesión
                        </Link>
                        <Link :href="registerCreate().url" class="btn btn-compact-emerald">
                            Registrarse
                        </Link>
                    </template>

                    <button
                        class="btn btn-light d-lg-none ms-1"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#mobileNav"
                        aria-expanded="false"
                        aria-controls="mobileNav"
                    >
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </div>

            <div id="mobileNav" class="collapse d-lg-none pb-2">
                <NavbarItems :items="navbarItems" stacked />
            </div>
        </div>
    </header>
</template>
