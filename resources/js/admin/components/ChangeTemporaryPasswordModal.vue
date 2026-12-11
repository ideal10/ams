<script setup lang="ts">
/**
 * First sign-in with a temporary password (auth.user.mustChangePassword):
 * covers the whole panel until the user picks their own password. It can't
 * be dismissed; signing out is the only other way out.
 */
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { destroy as logout } from '@/actions/App/Http/Controllers/Auth/AuthenticatedSessionController';
import { replaceTemporary } from '@/actions/App/Http/Controllers/Auth/PasswordController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import Modal from '@/admin/components/Modal.vue';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';

const page = usePage<AdminPageProps>();

const show = computed(() => !!page.props.auth.user?.mustChangePassword);
const visible = ref(false);
const form = useForm({ password: '', password_confirmation: '' });

const MIN = 8;
const longEnough = computed(() => form.password.length >= MIN);
const matches = computed(() => form.password !== '' && form.password === form.password_confirmation);

function submit(): void {
    form.put(replaceTemporary.url(), {
        errorBag: 'temporaryPassword',
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <Modal :show="show" max-width="md" focusable>
        <form class="p-6 sm:p-8" @submit.prevent="submit">
            <div class="icon-tile mx-auto mb-4 h-14 w-14 rounded-2xl">
                <AdminIcon name="shield-check" class="h-7 w-7" />
            </div>

            <h3 class="text-center text-lg font-semibold text-slate-900">
                {{ __('¡Hola, :name!', { name: page.props.auth.user?.name }) }}
            </h3>
            <p class="mt-1 text-center text-sm text-slate-500">
                {{ __('Entraste con una clave temporal. Antes de continuar, elige tu propia contraseña.') }}
            </p>

            <div class="mt-6 space-y-4">
                <div>
                    <InputLabel for="new-password" :value="__('Nueva contraseña')" />
                    <div class="relative mt-1">
                        <TextInput id="new-password" v-model="form.password" :type="visible ? 'text' : 'password'" class="block w-full pr-11" autocomplete="new-password" required />
                        <button type="button" class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-emerald-600" :aria-label="visible ? __('Ocultar contraseña') : __('Mostrar contraseña')" @click="visible = !visible">
                            <AdminIcon :name="visible ? 'eye-slash' : 'eye'" class="h-5 w-5" />
                        </button>
                    </div>
                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div>
                    <InputLabel for="new-password-confirmation" :value="__('Confirmar contraseña')" />
                    <TextInput id="new-password-confirmation" v-model="form.password_confirmation" :type="visible ? 'text' : 'password'" class="mt-1 block w-full" autocomplete="new-password" required />
                    <InputError :message="form.errors.password_confirmation" class="mt-2" />
                </div>

                <ul class="space-y-1 text-xs">
                    <li :class="['flex items-center gap-2 transition-colors', longEnough ? 'text-emerald-600' : 'text-slate-400']">
                        <AdminIcon name="check" class="h-4 w-4" />
                        {{ __('Al menos :count caracteres', { count: MIN }) }}
                    </li>
                    <li :class="['flex items-center gap-2 transition-colors', matches ? 'text-emerald-600' : 'text-slate-400']">
                        <AdminIcon name="check" class="h-4 w-4" />
                        {{ __('Las dos contraseñas coinciden') }}
                    </li>
                </ul>
            </div>

            <button type="submit" class="btn-primary mt-6 w-full" :disabled="form.processing">
                {{ __('Guardar mi contraseña') }}
            </button>

            <p class="mt-4 text-center text-xs text-slate-400">
                <Link :href="logout.url()" method="post" as="button" class="font-semibold hover:text-emerald-600">{{ __('Log Out') }}</Link>
            </p>
        </form>
    </Modal>
</template>
