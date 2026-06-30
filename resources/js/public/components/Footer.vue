<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Copyright from '@/shared/components/Copyright.vue';
import { useTenant } from '@/shared/composables/useTenant';
import { usePublicUser } from '@/public/composables/usePublicUser';
import type { Tenant } from '@/shared/types/models/Tenant';
import { index as propertyTaxIndex } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import { create as registerCreate } from '@/actions/App/Public/Http/Controllers/Auth/RegisteredUserController';

const tenant = useTenant() as Tenant;
const user = usePublicUser();
</script>

<template>
    <footer>
        <section class="section-brand">
            <div class="container">
                <div class="row align-items-center g-3">
                    <div class="col-md-8">
                        <h2 class="h4 fw-bold text-white mb-1">¿Listo para pagar tus impuestos?</h2>
                        <p class="mb-0" style="color: rgba(255,255,255,0.85);">
                            Consulta tu predio y realiza el pago en línea en pocos minutos.
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <Link :href="propertyTaxIndex().url" class="btn btn-on-brand">
                            <i class="bi bi-search me-1"></i>
                            Consultar predio
                        </Link>
                        <Link v-if="!user" :href="registerCreate().url" class="btn btn-link text-white text-decoration-underline ms-2 d-none d-sm-inline">
                            Crear cuenta
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <section class="section-brand-dark">
            <div class="container">
                <div class="row g-4">
                    <div class="col-md-5">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <span class="brand-mark">
                                <i class="bi bi-buildings-fill"></i>
                            </span>
                            <span class="d-flex flex-column lh-1">
                                <span class="fw-bold text-white" style="font-size: 1rem;">{{ tenant.name }}</span>
                                <span class="small" style="color: rgba(255,255,255,0.65);">{{ tenant.department }}</span>
                            </span>
                        </div>
                        <p class="small mb-0" style="color: rgba(255,255,255,0.7);">
                            {{ tenant.slogan }}
                        </p>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="foot-kicker">Ubicación</div>
                        <p class="small mb-1" style="color: rgba(255,255,255,0.85);">
                            <i class="bi bi-geo-alt me-1"></i>{{ tenant.address }}
                        </p>
                        <p class="small mb-0" style="color: rgba(255,255,255,0.6);">
                            {{ tenant.department }}
                        </p>
                    </div>

                    <div class="col-md-4 col-sm-6">
                        <div class="foot-kicker">Contacto</div>
                        <p class="small mb-1" style="color: rgba(255,255,255,0.85);">
                            <i class="bi bi-telephone me-1"></i>{{ tenant.phone_number }}
                        </p>
                        <p class="small mb-1" style="color: rgba(255,255,255,0.85);">
                            <i class="bi bi-envelope me-1"></i>{{ tenant.email }}
                        </p>
                        <p v-if="tenant.website" class="small mb-0" style="color: rgba(255,255,255,0.85);">
                            <i class="bi bi-globe me-1"></i>{{ tenant.website }}
                        </p>
                    </div>
                </div>

                <hr class="my-4" style="border-color: rgba(255,255,255,0.08);">

                <p class="text-center mb-0 small" style="color: rgba(255,255,255,0.6);">
                    <Copyright />
                </p>
            </div>
        </section>
    </footer>
</template>
