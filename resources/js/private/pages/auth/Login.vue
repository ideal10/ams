<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { store as loginStore } from '@/actions/App/Private/Http/Controllers/Auth/AuthenticatedSessionController';
import Copyright from '@/shared/components/Copyright.vue';
import Alerts from '@/shared/components/Alerts.vue';
import type { LoginForm } from '@/private/types/models/PrivateUser';
import { useAppName } from '@/shared/composables/useAppName';

const appName = useAppName();
const title = `Sign in - ${appName}`;

const form = useForm<LoginForm>({
    username: '',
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
    <Head :title></Head>

    <div class="login">
        <main class="mx-auto w-100" style="max-width: 360px;">
            <form @submit.prevent="form.post(loginStore())" class="text-center">
                <i class="mb-4 text-primary bi bi-person-vcard-fill" style="font-size: 4.5rem;"></i>

                <h1 class="h3 mb-3 fw-normal">Please sign in</h1>

                <Alerts></Alerts>

                <div class="form-floating mb-3">
                    <input type="text" id="inputUsername" placeholder="Username" required autofocus v-model="form.username" class="form-control">
                    <label for="inputUsername">Username</label>
                </div>

                <div class="form-floating mb-3">
                    <input type="password" id="inputPassword" placeholder="Password" required v-model="form.password" class="form-control">
                    <label for="inputPassword">Password</label>
                </div>

                <div class="form-check mb-3 text-start">
                    <input type="checkbox" id="rememberMe" v-model="form.remember" class="form-check-input">
                    <label class="form-check-label" for="rememberMe">
                        Remember me
                    </label>
                </div>

                <button class="btn btn-primary w-100 btn-lg" type="submit">
                    Sign in
                </button>

                <p class="mt-5 mb-3 text-muted"><Copyright></Copyright></p>
            </form>
        </main>
    </div>
</template>
