<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { store as confirmPassword } from '@/actions/App/Http/Controllers/Auth/ConfirmablePasswordController';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import GuestLayout from '@/admin/layouts/GuestLayout.vue';

const form = useForm({ password: '' });

function submit(): void {
    form.post(confirmPassword.url(), { onFinish: () => form.reset() });
}
</script>

<template>
    <Head :title="__('Confirm Password')" />

    <GuestLayout>
        <div class="mb-4 text-sm text-gray-600">
            {{ __('This is a secure area of the application. Please confirm your password before continuing.') }}
        </div>

        <form method="POST" :action="confirmPassword.url()" @submit.prevent="submit">
            <div>
                <InputLabel for="password" :value="__('Password')" />

                <TextInput id="password" v-model="form.password" class="block mt-1 w-full"
                    type="password"
                    name="password"
                    required autocomplete="current-password" autofocus />

                <InputError :message="form.errors.password" class="mt-2" />
            </div>

            <div class="flex justify-end mt-4">
                <PrimaryButton :disabled="form.processing">
                    {{ __('Confirm') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
