<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { UiButton, UiCheckbox, UiIcon, UiInput } from '@ideal10/stylebook';
import { store as loginStore } from '@/actions/App/Office/Http/Controllers/Auth/AuthenticatedSessionController';
import Copyright from '@/shared/components/Copyright.vue';
import FlashMessages from '@/office/components/state/FlashMessages.vue';
import type { LoginForm } from '@/office/types/models/OfficeUser';
import { useAppName } from '@/shared/composables/useAppName';

const appName = useAppName();
const title = `Sign in - ${appName}`;

const form = useForm<LoginForm>({
    username: '',
    password: '',
    remember: false
});
</script>

<template>
    <Head :title></Head>

    <div class="flex min-h-screen w-full items-center justify-center bg-page py-10">
        <main class="mx-auto w-full max-w-90 px-4">
            <form class="flex flex-col gap-3 text-center" @submit.prevent="form.post(loginStore().url)">
                <UiIcon name="user" class="mx-auto size-16 text-primary"></UiIcon>

                <h1 class="m-0 text-xl font-normal">Please sign in</h1>

                <FlashMessages></FlashMessages>

                <UiInput
                    v-model="form.username"
                    label="Username"
                    placeholder="Username"
                    required
                    autofocus
                    :error="form.errors.username"
                ></UiInput>

                <UiInput
                    v-model="form.password"
                    type="password"
                    label="Password"
                    placeholder="Password"
                    required
                    :error="form.errors.password"
                ></UiInput>

                <div class="text-left">
                    <UiCheckbox v-model="form.remember" label="Remember me"></UiCheckbox>
                </div>

                <UiButton type="submit" variant="primary" size="lg" block :loading="form.processing" label="Sign in"></UiButton>

                <p class="mt-8 text-muted"><Copyright></Copyright></p>
            </form>
        </main>
    </div>
</template>
