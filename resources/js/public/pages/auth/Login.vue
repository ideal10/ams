<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Copyright from '@/shared/components/Copyright.vue';
import FloatingInput from '@/public/components/FloatingInput.vue';
import SubmitButton from '@/public/components/SubmitButton.vue';
import { store } from '@/actions/App/Public/Http/Controllers/Auth/AuthenticatedSessionController';
import type { LoginForm } from '@/public/types/models/PublicUser';

const form = useForm<LoginForm>({
    email: '',
    password: '',
    remember: false
});
</script>

<style scoped>
.login {
    display: flex;
    width: 100%;
    height: 100%;
    align-items: center;
    justify-content: center;
    padding-top: 40px;
    padding-bottom: 40px;
    background-color: #f5f5f5;
}
</style>

<template>
    <div class="login">
        <main class="mx-auto w-100" style="max-width: 360px;">
            <form @submit.prevent="form.post(store().url)" class="text-center">
                <i class="mb-4 text-primary bi bi-people-fill" style="font-size: 4.5rem;"></i>

                <h1 class="h3 mb-3 fw-normal">Iniciar sesión</h1>

                <FloatingInput id="inputEmail" label="Correo electrónico" v-model="form.email" required autofocus />
                <FloatingInput id="inputPassword" label="Contraseña" type="password" v-model="form.password" required />

                <div class="form-check mb-3 text-start">
                    <input type="checkbox" id="rememberMe" v-model="form.remember" class="form-check-input">
                    <label class="form-check-label" for="rememberMe">
                        Mantén mi sesión iniciada
                    </label>
                </div>

                <SubmitButton label="Iniciar sesión" :processing="form.processing" />

                <p class="mt-5 mb-3 text-muted"><Copyright /></p>
            </form>
        </main>
    </div>
</template>
