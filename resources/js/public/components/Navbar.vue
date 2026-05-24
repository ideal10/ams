<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import NavbarItems from '@/public/components/NavbarItems.vue';
import { usePublicUser } from '@/public/composables/usePublicUser';

const user = usePublicUser();

const navbarItems = [
    { href: route('public.home'), label: 'Inicio', icon: 'house-door' },
    { href: route('public.property-tax.index'), label: 'Impuesto Predial', icon: 'journals' },
];
</script>

<template>
    <header class="p-3 border-bottom">
        <div class="container">
            <div class="d-flex flex-wrap align-items-center justify-content-center justify-content-lg-start">
                <!--
                <a href="/" class="d-flex align-items-center mb-2 mb-lg-0 link-body-emphasis text-decoration-none">
                    <svg class="bi me-2" width="40" height="32" role="img" aria-label="Bootstrap"><use xlink:href="#bootstrap"></use></svg>
                </a>
                -->

                <NavbarItems :items="navbarItems"></NavbarItems>

                <div v-if="user" class="dropdown text-end">
                    <a href="#" class="d-block link-body-emphasis text-decoration-none dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <!-- <img src="https://github.com/mdo.png" alt="mdo" width="32" height="32" class="rounded-circle"> -->
                        <i class="rounded-circle bi bi-person-circle" style="font-size: 1.8rem;"></i>
                    </a>

                    <ul class="dropdown-menu text-small" style="">
                        <li>
                            <p class="dropdown-header">
                                {{ user.name }}
                            </p>
                        </li>

                        <li>
                            <hr class="dropdown-divider">
                        </li>

                        <li>
                            <a href="#" class="dropdown-item">
                                Configuración
                            </a>
                            <!--
                            <Link :href="route('public.profile.edit')" class="dropdown-item">
                                Configuración
                            </Link>
                            -->
                        </li>

                        <li>
                            <hr class="dropdown-divider">
                        </li>

                        <li>
                            <Link method="post" :href="route('public.logout')" class="dropdown-item">
                                Cerrar sesión
                            </Link>
                        </li>
                    </ul>
                </div>
                <div v-else>
                    <Link :href="route('public.login')" class="btn btn-outline-primary me-2">
                        Iniciar sesión
                    </Link>

                    <Link :href="route('public.register')" class="btn btn-primary">
                        Registrarse
                    </Link>
                </div>
            </div>
        </div>
    </header>
</template>
