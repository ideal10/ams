<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Copyright from '@/shared/components/Copyright.vue';
import { useEntity } from '@/shared/composables/useEntity';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';
import { store } from '@/actions/App/Counter/Http/Controllers/Auth/RegisteredUserController';
import { create as loginCreate } from '@/actions/App/Counter/Http/Controllers/Auth/AuthenticatedSessionController';
import { index as homeIndex } from '@/actions/App/Counter/Http/Controllers/Page/HomeController';
import type { RegisterForm } from '@/counter/types/models/CounterUser';

const entity = useEntity() as CurrentEntity;

const form = useForm<RegisterForm>({
    username: null,
    name: '',
    email: '',
    phone_number: null,
    address: null,
    identification_type: null,
    identification_number: null,
    password: '',
    password_confirmation: ''
});
</script>

<template>
    <Head :title="`Crear cuenta - ${entity.name}`" />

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
                    Crea tu cuenta<br><span class="accent">en minutos.</span>
                </h2>
                <p class="aside-lead">
                    Regístrate para acceder a tus trámites desde cualquier lugar y mantener tu información siempre a la mano.
                </p>
                <ul class="aside-list">
                    <li>
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Acceso a tu historial de predios</span>
                    </li>
                    <li>
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Notificaciones y comprobantes en línea</span>
                    </li>
                    <li>
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Tus datos protegidos y privados</span>
                    </li>
                </ul>
            </div>

            <div class="small" style="color: rgba(255,255,255,0.55);">
                <Copyright />
            </div>
        </aside>

        <div class="auth-form-wrap">
            <div class="auth-form-card auth-form-card-wide">
                <div class="text-center mb-4 d-lg-none">
                    <span class="brand-mark mb-3">
                        <i class="bi bi-buildings-fill"></i>
                    </span>
                </div>

                <h1 class="heading-card mb-1" style="font-size: 1.5rem; font-weight: 800;">Crear cuenta</h1>
                <p class="text-muted-pub mb-4">Completa tus datos para empezar a usar el portal.</p>

                <form @submit.prevent="form.post(store())" novalidate>
                    <div class="form-floating mb-3">
                        <input
                            id="inputName"
                            v-model="form.name"
                            type="text"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.name }"
                            placeholder="Nombre completo"
                            required
                            autofocus
                        >
                        <label for="inputName">Nombre completo *</label>
                        <div v-if="form.errors.name" class="invalid-feedback">{{ form.errors.name }}</div>
                    </div>

                    <div class="form-floating mb-3">
                        <input
                            id="inputEmail"
                            v-model="form.email"
                            type="email"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.email }"
                            placeholder="Correo electrónico"
                            required
                        >
                        <label for="inputEmail">Correo electrónico *</label>
                        <div v-if="form.errors.email" class="invalid-feedback">{{ form.errors.email }}</div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input
                                    id="inputPhone"
                                    v-model="form.phone_number"
                                    type="tel"
                                    class="form-control"
                                    :class="{ 'is-invalid': form.errors.phone_number }"
                                    placeholder="Teléfono"
                                >
                                <label for="inputPhone">Teléfono</label>
                                <div v-if="form.errors.phone_number" class="invalid-feedback">{{ form.errors.phone_number }}</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input
                                    id="inputIdNumber"
                                    v-model="form.identification_number"
                                    type="text"
                                    class="form-control"
                                    :class="{ 'is-invalid': form.errors.identification_number }"
                                    placeholder="Documento"
                                >
                                <label for="inputIdNumber">Documento</label>
                                <div v-if="form.errors.identification_number" class="invalid-feedback">{{ form.errors.identification_number }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="form-floating mb-3">
                        <input
                            id="inputAddress"
                            v-model="form.address"
                            type="text"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.address }"
                            placeholder="Dirección"
                        >
                        <label for="inputAddress">Dirección</label>
                        <div v-if="form.errors.address" class="invalid-feedback">{{ form.errors.address }}</div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input
                                    id="inputPassword"
                                    v-model="form.password"
                                    type="password"
                                    class="form-control"
                                    :class="{ 'is-invalid': form.errors.password }"
                                    placeholder="Contraseña"
                                    required
                                >
                                <label for="inputPassword">Contraseña *</label>
                                <div v-if="form.errors.password" class="invalid-feedback">{{ form.errors.password }}</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input
                                    id="inputPasswordConfirm"
                                    v-model="form.password_confirmation"
                                    type="password"
                                    class="form-control"
                                    :class="{ 'is-invalid': form.errors.password }"
                                    placeholder="Confirmar contraseña"
                                    required
                                >
                                <label for="inputPasswordConfirm">Confirmar *</label>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-emerald w-100 btn-lg" :disabled="form.processing">
                        <span v-if="form.processing">
                            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            Creando cuenta…
                        </span>
                        <span v-else>Crear cuenta</span>
                    </button>
                </form>

                <p class="text-center text-muted-pub small mt-4 mb-0">
                    ¿Ya tienes cuenta?
                    <Link :href="loginCreate()" class="link-arrow ms-1">
                        Inicia sesión
                        <i class="bi bi-arrow-right"></i>
                    </Link>
                </p>
            </div>
        </div>
    </div>
</template>
