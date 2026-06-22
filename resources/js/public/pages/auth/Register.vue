<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Copyright from '@/shared/components/Copyright.vue';
import { store } from '@/actions/App/Public/Http/Controllers/Auth/RegisteredUserController';
import type { RegisterForm } from '@/public/types/models/PublicUser';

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

<style scoped>
.register {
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
    <div class="register">
        <main class="mx-auto w-100" style="max-width: 360px;">
            <form @submit.prevent="form.post(store().url)" class="text-center">
                <!-- <img class="mb-4" src="https://getbootstrap.com/docs/5.3/assets/brand/bootstrap-logo.svg" alt="" width="72" height="72"> -->
                <i class="mb-4 text-primary bi bi-person-fill-add" style="font-size: 4.5rem;"></i>

                <h1 class="h3 mb-3 fw-normal">Registro de usuario</h1>

                <div class="form-floating mb-3">
                    <input type="text" id="inputName" placeholder="Nombre" required autofocus v-model="form.name" class="form-control">
                    <label for="inputName">Nombre <span class="text-danger">*</span></label>
                </div>

                <div class="form-floating mb-3">
                    <input type="text" id="inputEmail" placeholder="Correo electrónico" required autofocus v-model="form.email" class="form-control">
                    <label for="inputEmail">Correo electrónico <span class="text-danger">*</span></label>
                </div>

                <div class="form-floating mb-3">
                    <input type="text" id="inputPhoneNumber" placeholder="Número Telefónico" required autofocus v-model="form.phone_number" class="form-control">
                    <label for="inputPhoneNumber">Número Telefónico</label>
                </div>

                <div class="form-floating mb-3">
                    <input type="text" id="inputAddress" placeholder="Dirección" required autofocus v-model="form.address" class="form-control">
                    <label for="inputAddress">Dirección Completa</label>
                    <div id="addressHelpBlock" class="form-text">
                        (Dirección, Barrio, Ciudad, Departamento)
                    </div>
                </div>

                <div class="form-floating mb-3">
                    <input type="password" id="inputPassword" placeholder="Password" required v-model="form.password" class="form-control">
                    <label for="inputPassword">Contraseña <span class="text-danger">*</span></label>
                </div>

                <div class="form-floating mb-3">
                    <input type="password" id="inputPasswordConfirmation" placeholder="Password Confirmation" required v-model="form.password_confirmation" class="form-control">
                    <label for="inputPasswordConfirmation">Confirmar Contraseña <span class="text-danger">*</span></label>
                </div>

                <button class="btn btn-primary w-100 btn-lg" type="submit">
                    Registrarme
                </button>

                <p class="mt-5 mb-3 text-muted"><Copyright></Copyright></p>
            </form>
        </main>
    </div>
</template>
