<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import NavbarItems from '@/public/components/NavbarItems.vue';
import { usePublicUser } from '@/public/composables/usePublicUser';
import { index as homeIndex } from '@/actions/App/Public/Http/Controllers/Page/HomeController';
import { index as propertyTaxIndex } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import { create as loginCreate, destroy as logout } from '@/actions/App/Public/Http/Controllers/Auth/AuthenticatedSessionController';
import { create as registerCreate } from '@/actions/App/Public/Http/Controllers/Auth/RegisteredUserController';

const user = usePublicUser();

const navbarItems = [
    { href: homeIndex().url, label: 'Inicio', icon: 'house-door' },
    { href: propertyTaxIndex().url, label: 'Impuesto Predial', icon: 'journals' },
];
</script>

<template>
    <header class="p-3 border-bottom">
        <div class="container">
            <div class="d-flex flex-wrap align-items-center justify-content-center justify-content-lg-start">
                <NavbarItems :items="navbarItems"></NavbarItems>

                <div v-if="user" class="dropdown text-end">
                    <a href="#" class="d-block link-body-emphasis text-decoration-none dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="rounded-circle bi bi-person-circle" style="font-size: 1.8rem;"></i>
                    </a>

                    <ul class="dropdown-menu text-small">
                        <li>
                            <p class="dropdown-header">{{ user.name }}</p>
                        </li>

                        <li><hr class="dropdown-divider"></li>

                        <li>
                            <a href="#" class="dropdown-item">Configuración</a>
                        </li>

                        <li><hr class="dropdown-divider"></li>

                        <li>
                            <Link method="post" :href="logout().url" class="dropdown-item">
                                Cerrar sesión
                            </Link>
                        </li>
                    </ul>
                </div>
                <div v-else>
                    <Link :href="loginCreate().url" class="btn btn-outline-primary me-2">
                        Iniciar sesión
                    </Link>

                    <Link :href="registerCreate().url" class="btn btn-primary">
                        Registrarse
                    </Link>
                </div>
            </div>
        </div>
    </header>
</template>
