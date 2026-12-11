<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { store as loginStore } from '@/actions/App/Http/Controllers/Auth/AuthenticatedSessionController';
import { create as forgotPassword } from '@/actions/App/Http/Controllers/Auth/PasswordResetLinkController';
import AuthSessionStatus from '@/admin/components/form/AuthSessionStatus.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import GuestLayout from '@/admin/layouts/GuestLayout.vue';

defineProps<{ status?: string | null; canResetPassword?: boolean }>();

const form = useForm({ username: '', password: '', remember: false });

function submit(): void {
    form.post(loginStore.url(), { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head :title="__('Log in')" />

    <GuestLayout>
        <AuthSessionStatus class="mb-4" :status="status" />

        <form method="POST" :action="loginStore.url()" @submit.prevent="submit">
            <div>
                <InputLabel for="username" :value="__('Usuario o correo')" />
                <TextInput id="username" v-model="form.username" class="block mt-1 w-full" type="text" name="username" required autofocus autocomplete="username" autocapitalize="off" spellcheck="false" />
                <InputError :message="form.errors.username" class="mt-2" />
            </div>

            <div class="mt-4">
                <InputLabel for="password" :value="__('Password')" />

                <TextInput id="password" v-model="form.password" class="block mt-1 w-full"
                    type="password"
                    name="password"
                    required autocomplete="current-password" />

                <InputError :message="form.errors.password" class="mt-2" />
            </div>

            <div class="block mt-4">
                <label for="remember_me" class="inline-flex items-center">
                    <input id="remember_me" v-model="form.remember" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" name="remember">
                    <span class="ms-2 text-sm text-gray-600">{{ __('Remember me') }}</span>
                </label>
            </div>

            <div class="flex items-center justify-end mt-4">
                <Link v-if="canResetPassword" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" :href="forgotPassword.url()">
                    {{ __('Forgot your password?') }}
                </Link>

                <PrimaryButton class="ms-3" :disabled="form.processing">
                    {{ __('Log in') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
