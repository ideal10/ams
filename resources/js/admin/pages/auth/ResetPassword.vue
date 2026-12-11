<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { store as resetPassword } from '@/actions/App/Http/Controllers/Auth/NewPasswordController';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import GuestLayout from '@/admin/layouts/GuestLayout.vue';

const props = defineProps<{ token: string; username?: string | null }>();

const form = useForm({ token: props.token, username: props.username ?? '', password: '', password_confirmation: '' });

function submit(): void {
    form.post(resetPassword.url(), { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head :title="__('Reset Password')" />

    <GuestLayout>
        <form method="POST" :action="resetPassword.url()" @submit.prevent="submit">
            <div>
                <InputLabel for="username" :value="__('Usuario')" />
                <TextInput id="username" v-model="form.username" class="block mt-1 w-full" type="text" name="username" required :autofocus="!form.username" autocomplete="username" autocapitalize="none" spellcheck="false" />
                <InputError :message="form.errors.username" class="mt-2" />
            </div>

            <div class="mt-4">
                <InputLabel for="password" :value="__('Password')" />
                <TextInput id="password" v-model="form.password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
                <InputError :message="form.errors.password" class="mt-2" />
            </div>

            <div class="mt-4">
                <InputLabel for="password_confirmation" :value="__('Confirm Password')" />

                <TextInput id="password_confirmation" v-model="form.password_confirmation" class="block mt-1 w-full"
                    type="password"
                    name="password_confirmation" required autocomplete="new-password" />

                <InputError :message="form.errors.password_confirmation" class="mt-2" />
            </div>

            <div class="flex items-center justify-end mt-4">
                <PrimaryButton :disabled="form.processing">
                    {{ __('Reset Password') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
