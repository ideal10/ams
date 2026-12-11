<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { store as sendResetLink } from '@/actions/App/Http/Controllers/Auth/PasswordResetLinkController';
import AuthSessionStatus from '@/admin/components/form/AuthSessionStatus.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import GuestLayout from '@/admin/layouts/GuestLayout.vue';

defineProps<{ status?: string | null }>();

const form = useForm({ username: '' });
</script>

<template>
    <Head :title="__('Forgot your password?')" />

    <GuestLayout>
        <div class="mb-4 text-sm text-gray-600">
            {{ __('¿Olvidaste tu contraseña? Escribe tu usuario y te enviaremos al correo de tu cuenta un enlace para elegir una nueva.') }}
        </div>

        <AuthSessionStatus class="mb-4" :status="status" />

        <form method="POST" :action="sendResetLink.url()" @submit.prevent="form.post(sendResetLink.url())">
            <div>
                <InputLabel for="username" :value="__('Usuario')" />
                <TextInput id="username" v-model="form.username" class="block mt-1 w-full" type="text" name="username" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" />
                <InputError :message="form.errors.username" class="mt-2" />
            </div>

            <div class="flex items-center justify-end mt-4">
                <PrimaryButton :disabled="form.processing">
                    {{ __('Email Password Reset Link') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
