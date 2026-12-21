<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/counter/tailwind/components/AuthLayout.vue';
import TextField from '@/counter/tailwind/components/TextField.vue';
import { store } from '@/actions/App/Counter/Http/Controllers/Auth/RegisteredUserController';
import { create as loginCreate } from '@/actions/App/Counter/Http/Controllers/Auth/AuthenticatedSessionController';
import type { RegisterForm } from '@/counter/types/models/CounterUser';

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
    <AuthLayout
        title="Crear cuenta"
        heading="Crea tu cuenta"
        accent="en minutos."
        lead="Regístrate para acceder a tus trámites desde cualquier lugar y mantener tu información siempre a la mano."
        :points="['Acceso a tu historial de predios', 'Notificaciones y comprobantes en línea', 'Tus datos protegidos y privados']"
        wide
    >
        <h1 class="tw:mb-1 tw:text-2xl tw:font-extrabold tw:text-slate-900">Crear cuenta</h1>
        <p class="tw:mb-6 tw:text-sm tw:text-slate-500">Completa tus datos para empezar a usar el portal.</p>

        <form class="tw:flex tw:flex-col tw:gap-4" novalidate @submit.prevent="form.post(store())">
            <TextField id="inputName" v-model="form.name" label="Nombre completo *" autocomplete="name" :error="form.errors.name" required autofocus />
            <TextField id="inputEmail" v-model="form.email" type="email" label="Correo electrónico *" autocomplete="email" :error="form.errors.email" required />

            <div class="tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-2">
                <TextField id="inputPhone" v-model="form.phone_number" type="tel" label="Teléfono" autocomplete="tel" :error="form.errors.phone_number" />
                <TextField id="inputIdNumber" v-model="form.identification_number" label="Documento" :error="form.errors.identification_number" />
            </div>

            <TextField id="inputAddress" v-model="form.address" label="Dirección" autocomplete="street-address" :error="form.errors.address" />

            <div class="tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-2">
                <TextField id="inputPassword" v-model="form.password" type="password" label="Contraseña *" autocomplete="new-password" :error="form.errors.password" required />
                <TextField id="inputPasswordConfirm" v-model="form.password_confirmation" type="password" label="Confirmar *" autocomplete="new-password" required />
            </div>

            <button type="submit" class="ct-btn ct-btn-primary tw:mt-2 tw:w-full tw:py-2.5 tw:text-base" :disabled="form.processing">
                <span v-if="form.processing" class="tw:inline-block tw:size-4 tw:animate-spin tw:rounded-full tw:border-2 tw:border-white tw:border-t-transparent" aria-hidden="true"></span>
                {{ form.processing ? 'Creando cuenta…' : 'Crear cuenta' }}
            </button>
        </form>

        <p class="tw:mt-6 tw:text-center tw:text-sm tw:text-slate-500">
            ¿Ya tienes cuenta?
            <Link :href="loginCreate()" class="ct-link tw:ml-1 tw:inline-flex tw:items-center tw:gap-1">
                Inicia sesión
                <i class="bi bi-arrow-right"></i>
            </Link>
        </p>
    </AuthLayout>
</template>
