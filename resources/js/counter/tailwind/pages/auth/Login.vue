<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/counter/tailwind/components/AuthLayout.vue';
import TextField from '@/counter/tailwind/components/TextField.vue';
import { store } from '@/actions/App/Counter/Http/Controllers/Auth/AuthenticatedSessionController';
import { create as registerCreate } from '@/actions/App/Counter/Http/Controllers/Auth/RegisteredUserController';
import InlineAlert from '@/counter/tailwind/components/InlineAlert.vue';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';
import type { LoginForm } from '@/counter/types/models/CounterUser';

const flash = useFlashMessages();

const form = useForm<LoginForm>({
    email: '',
    password: '',
    remember: false
});
</script>

<template>
    <AuthLayout
        title="Iniciar sesión"
        heading="Tus trámites,"
        accent="más simples."
        lead="Accede a tu cuenta para consultar predios, revisar tu historial y realizar pagos seguros desde cualquier lugar."
        :points="['Consulta de predios e historial de pagos', 'Pagos seguros en línea, sin filas', 'Acceso disponible 24/7']"
    >
        <h1 class="tw:mb-1 tw:text-2xl tw:font-extrabold tw:text-slate-900">Iniciar sesión</h1>
        <p class="tw:mb-6 tw:text-sm tw:text-slate-500">Ingresa tus credenciales para acceder a tu cuenta.</p>

        <InlineAlert v-if="flash.error" variant="danger" :message="flash.error" />

        <form class="tw:flex tw:flex-col tw:gap-4" novalidate @submit.prevent="form.post(store())">
            <TextField id="inputEmail" v-model="form.email" type="email" label="Correo electrónico" autocomplete="email" :error="form.errors.email" required autofocus />
            <TextField id="inputPassword" v-model="form.password" type="password" label="Contraseña" autocomplete="current-password" :error="form.errors.password" required />

            <label for="rememberMe" class="tw:flex tw:items-center tw:gap-2 tw:text-sm tw:text-slate-600">
                <input id="rememberMe" v-model="form.remember" type="checkbox" class="ct-checkbox">
                Mantener sesión iniciada
            </label>

            <button type="submit" class="ct-btn ct-btn-primary tw:w-full tw:py-2.5 tw:text-base" :disabled="form.processing">
                <span v-if="form.processing" class="tw:inline-block tw:size-4 tw:animate-spin tw:rounded-full tw:border-2 tw:border-white tw:border-t-transparent" aria-hidden="true"></span>
                {{ form.processing ? 'Iniciando…' : 'Iniciar sesión' }}
            </button>
        </form>

        <p class="tw:mt-6 tw:text-center tw:text-sm tw:text-slate-500">
            ¿No tienes cuenta?
            <Link :href="registerCreate()" class="ct-link tw:ml-1 tw:inline-flex tw:items-center tw:gap-1">
                Regístrate aquí
                <i class="bi bi-arrow-right"></i>
            </Link>
        </p>
    </AuthLayout>
</template>
