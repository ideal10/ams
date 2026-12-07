<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Copyright from '@/shared/components/Copyright.vue';
import { useEntity } from '@/shared/composables/useEntity';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';
import { store } from '@/actions/App/Counter/Http/Controllers/Auth/AuthenticatedSessionController';
import { create as registerCreate } from '@/actions/App/Counter/Http/Controllers/Auth/RegisteredUserController';
import { index as homeIndex } from '@/actions/App/Counter/Http/Controllers/Page/HomeController';
import InlineAlert from '@/counter/components/InlineAlert.vue';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';
import type { LoginForm } from '@/counter/types/models/CounterUser';

const entity = useEntity() as CurrentEntity;
const flash = useFlashMessages();

const form = useForm<LoginForm>({
    email: '',
    password: '',
    remember: false
});
</script>

<template>
    <Head :title="`Iniciar sesión - ${entity.name}`" />

    <div class="auth-split">
        <aside class="auth-aside">
            <div>
                <Link :href="homeIndex()" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                    <span class="brand-mark">
                        <i class="bi bi-buildings-fill"></i>
                    </span>
                    <span class="d-flex flex-column lh-1">
                        <span class="fw-bold text-white">{{ entity.name }}</span>
                        <span class="small" style="color: rgba(255,255,255,0.7);">Portal de servicios</span>
                    </span>
                </Link>
            </div>

            <div>
                <h2 class="aside-heading mb-3">
                    Tus trámites,<br><span class="accent">más simples.</span>
                </h2>
                <p class="aside-lead">
                    Accede a tu cuenta para consultar predios, revisar tu historial y realizar pagos seguros desde cualquier lugar.
                </p>
                <ul class="aside-list">
                    <li>
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Consulta de predios e historial de pagos</span>
                    </li>
                    <li>
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Pagos seguros en línea, sin filas</span>
                    </li>
                    <li>
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Acceso disponible 24/7</span>
                    </li>
                </ul>
            </div>

            <div class="small" style="color: rgba(255,255,255,0.55);">
                <Copyright />
            </div>
        </aside>

        <div class="auth-form-wrap">
            <div class="auth-form-card">
                <div class="text-center mb-4 d-lg-none">
                    <span class="brand-mark mb-3">
                        <i class="bi bi-buildings-fill"></i>
                    </span>
                </div>

                <h1 class="heading-card mb-1" style="font-size: 1.5rem; font-weight: 800;">Iniciar sesión</h1>
                <p class="text-muted-pub mb-4">Ingresa tus credenciales para acceder a tu cuenta.</p>

                <InlineAlert v-if="flash.error" variant="danger" :message="flash.error" />

                <form @submit.prevent="form.post(store())" novalidate>
                    <div class="form-floating mb-3">
                        <input
                            id="inputEmail"
                            v-model="form.email"
                            type="email"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.email }"
                            placeholder="Correo electrónico"
                            required
                            autofocus
                        >
                        <label for="inputEmail">Correo electrónico</label>
                        <div v-if="form.errors.email" class="invalid-feedback">{{ form.errors.email }}</div>
                    </div>

                    <div class="form-floating mb-3">
                        <input
                            id="inputPassword"
                            v-model="form.password"
                            type="password"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.password }"
                            placeholder="Contraseña"
                            required
                        >
                        <label for="inputPassword">Contraseña</label>
                        <div v-if="form.errors.password" class="invalid-feedback">{{ form.errors.password }}</div>
                    </div>

                    <div class="form-check mb-4">
                        <input id="rememberMe" v-model="form.remember" type="checkbox" class="form-check-input">
                        <label class="form-check-label text-muted-pub" for="rememberMe">
                            Mantener sesión iniciada
                        </label>
                    </div>

                    <button type="submit" class="btn btn-emerald w-100 btn-lg" :disabled="form.processing">
                        <span v-if="form.processing">
                            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            Iniciando…
                        </span>
                        <span v-else>Iniciar sesión</span>
                    </button>
                </form>

                <p class="text-center text-muted-pub small mt-4 mb-0">
                    ¿No tienes cuenta?
                    <Link :href="registerCreate()" class="link-arrow ms-1">
                        Regístrate aquí
                        <i class="bi bi-arrow-right"></i>
                    </Link>
                </p>
            </div>
        </div>
    </div>
</template>
