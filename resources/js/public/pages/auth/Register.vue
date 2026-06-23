<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Copyright from '@/shared/components/Copyright.vue';
import FloatingInput from '@/public/components/FloatingInput.vue';
import SubmitButton from '@/public/components/SubmitButton.vue';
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
                <i class="mb-4 text-primary bi bi-person-fill-add" style="font-size: 4.5rem;"></i>

                <h1 class="h3 mb-3 fw-normal">Registro de usuario</h1>

                <FloatingInput id="inputName" label="Nombre" v-model="form.name" required autofocus>
                    Nombre <span class="text-danger">*</span>
                </FloatingInput>

                <FloatingInput id="inputEmail" label="Correo electrónico" v-model="form.email" required>
                    Correo electrónico <span class="text-danger">*</span>
                </FloatingInput>

                <FloatingInput id="inputPhoneNumber" label="Número Telefónico" v-model="form.phone_number" />

                <FloatingInput id="inputAddress" label="Dirección Completa" v-model="form.address">
                    Dirección Completa
                </FloatingInput>

                <FloatingInput id="inputPassword" label="Contraseña" type="password" v-model="form.password" required>
                    Contraseña <span class="text-danger">*</span>
                </FloatingInput>

                <FloatingInput id="inputPasswordConfirmation" label="Confirmar Contraseña" type="password" v-model="form.password_confirmation" required>
                    Confirmar Contraseña <span class="text-danger">*</span>
                </FloatingInput>

                <SubmitButton label="Registrarme" :processing="form.processing" />

                <p class="mt-5 mb-3 text-muted"><Copyright /></p>
            </form>
        </main>
    </div>
</template>
