<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { update as updatePasswordAction } from '@/actions/App/Http/Controllers/Auth/PasswordController';
import { update as updateProfileAction } from '@/actions/App/Http/Controllers/ProfileController';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';

const props = defineProps<{
    user: { name: string; username: string; email: string | null; locale: string };
    canChangeUsername: boolean;
    /** Language code => name (config app.admin_locales). */
    locales: Record<string, string>;
}>();

const profile = useForm({ ...props.user, email: props.user.email ?? '' });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });

// "Guardado." shows for 2 s after each save.
const saved = ref<'profile' | 'password' | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;
function flashSaved(which: 'profile' | 'password'): void {
    saved.value = which;
    clearTimeout(timer);
    timer = setTimeout(() => (saved.value = null), 2000);
}

function updateProfile(): void {
    profile.patch(updateProfileAction.url(), {
        preserveScroll: true,
        onSuccess: () => flashSaved('profile'),
    });
}
function updatePassword(): void {
    password.put(updatePasswordAction.url(), {
        errorBag: 'updatePassword',
        preserveScroll: true,
        onSuccess: () => flashSaved('password'),
        onFinish: () => password.reset(),
    });
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Perfil')" />
        </template>

        <div class="mx-auto max-w-3xl space-y-6">
            <div class="card">
                <section>
                    <header>
                        <h2 class="text-lg font-bold text-slate-900">
                            {{ __('Información del perfil') }}
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            {{ __('Actualiza tu nombre, usuario y correo.') }}
                        </p>
                    </header>

                    <form method="post" class="mt-6 space-y-6" @submit.prevent="updateProfile">
                        <div>
                            <InputLabel for="name" :value="__('Nombre')" />
                            <TextInput id="name" v-model="profile.name" name="name" type="text" class="mt-1 block w-full" required autofocus autocomplete="name" />
                            <InputError class="mt-2" :message="profile.errors.name" />
                        </div>

                        <div>
                            <InputLabel for="username" :value="__('Usuario')" />
                            <TextInput id="username" v-model="profile.username" name="username" type="text" class="mt-1 block w-full" required autocapitalize="off" spellcheck="false" autocomplete="username"
                                       :readonly="!canChangeUsername" :class="!canChangeUsername && 'bg-slate-50 text-slate-500'" />
                            <p class="mt-1 text-sm text-slate-500">{{ canChangeUsername ? __('Con él entras al panel. Letras, números, punto, guion o guion bajo.') : __('Con él entras al panel. Para cambiarlo, pídeselo a un administrador.') }}</p>
                            <InputError class="mt-2" :message="profile.errors.username" />
                        </div>

                        <div>
                            <InputLabel for="email" :value="__('Correo')" />
                            <TextInput id="email" v-model="profile.email" name="email" type="email" class="mt-1 block w-full" autocomplete="email" />
                            <p class="mt-1 text-sm text-slate-500">{{ __('Opcional. Solo se usa para recuperar la contraseña por correo.') }}</p>
                            <InputError class="mt-2" :message="profile.errors.email" />
                        </div>

                        <div>
                            <InputLabel for="locale" :value="__('Idioma')" />
                            <select id="locale" v-model="profile.locale" name="locale" class="field-input mt-1 block w-full">
                                <option v-for="(language, code) in locales" :key="code" :value="code">{{ language }}</option>
                            </select>
                            <p class="mt-1 text-sm text-slate-500">{{ __('Idioma en el que ves el panel de administración. El sitio público siempre está en español.') }}</p>
                            <InputError class="mt-2" :message="profile.errors.locale" />
                        </div>

                        <div class="flex items-center gap-4">
                            <PrimaryButton :disabled="profile.processing">{{ __('Guardar') }}</PrimaryButton>

                            <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition ease-out duration-150" leave-active-class="transition ease-in duration-150">
                                <p v-if="saved === 'profile'" class="text-sm font-semibold text-emerald-700">{{ __('Guardado.') }}</p>
                            </Transition>
                        </div>
                    </form>
                </section>
            </div>

            <div class="card">
                <section>
                    <header>
                        <h2 class="text-lg font-bold text-slate-900">
                            {{ __('Cambiar contraseña') }}
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            {{ __('Usa una contraseña larga y difícil de adivinar para mantener tu cuenta segura.') }}
                        </p>
                    </header>

                    <form method="post" class="mt-6 space-y-6" @submit.prevent="updatePassword">
                        <div>
                            <InputLabel for="update_password_current_password" :value="__('Contraseña actual')" />
                            <TextInput id="update_password_current_password" v-model="password.current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                            <InputError :message="password.errors.current_password" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="update_password_password" :value="__('Nueva contraseña')" />
                            <TextInput id="update_password_password" v-model="password.password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                            <InputError :message="password.errors.password" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="update_password_password_confirmation" :value="__('Confirmar contraseña')" />
                            <TextInput id="update_password_password_confirmation" v-model="password.password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                            <InputError :message="password.errors.password_confirmation" class="mt-2" />
                        </div>

                        <div class="flex items-center gap-4">
                            <PrimaryButton :disabled="password.processing">{{ __('Guardar') }}</PrimaryButton>

                            <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition ease-out duration-150" leave-active-class="transition ease-in duration-150">
                                <p v-if="saved === 'password'" class="text-sm font-semibold text-emerald-700">{{ __('Guardado.') }}</p>
                            </Transition>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>
