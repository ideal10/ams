<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { index, resetPassword, store, update } from '@/actions/App/Http/Controllers/UserController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ResetPasswordModal from '@/admin/components/ResetPasswordModal.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';

// New user (user = null) or editing one. A new user gets a temporary
// password from the system, shown once on the users list.
const props = defineProps<{
    user: {
        id: number;
        name: string;
        username: string;
        email: string | null;
        role: string | null;
        pendingPassword: boolean;
        isMe: boolean;
        canChangeUsername: boolean;
    } | null;
    /** Role names this user may give, Super admin first. */
    roles: string[];
}>();

const form = useForm({
    name: props.user?.name ?? '',
    username: props.user?.username ?? '',
    email: props.user?.email ?? '',
    role: props.user?.role ?? '',
    send_email: true,
});

function submit(): void {
    if (props.user) {
        form.put(update.url(props.user.id));
    } else {
        form.post(store.url());
    }
}

const resetModal = ref<InstanceType<typeof ResetPasswordModal> | null>(null);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="user ? __('Editar usuario') : __('Nuevo usuario')" />
        </template>

        <div class="mx-auto max-w-3xl">
            <BackLink :href="index.url()" />

            <div class="card">
                <form method="POST" @submit.prevent="submit">
                    <div class="space-y-4">
                        <div>
                            <InputLabel for="name" :value="__('Nombre')" />
                            <TextInput id="name" v-model="form.name" name="name" type="text" class="mt-1 block w-full" required autofocus />
                            <InputError :message="form.errors.name" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="username" :value="__('Usuario')" />
                            <TextInput id="username" v-model="form.username" name="username" type="text" class="mt-1 block w-full" required autocapitalize="off" spellcheck="false" autocomplete="username"
                                       :readonly="user && !user.canChangeUsername" :class="user && !user.canChangeUsername && 'bg-slate-50 text-slate-500'" />
                            <p class="mt-1 text-xs text-slate-500">{{ user && !user.canChangeUsername ? __('Tu propio usuario no lo puedes cambiar: pídeselo a otra persona que pueda editar usuarios.') : __('Con él entras al panel. Letras, números, punto, guion o guion bajo.') }}</p>
                            <InputError :message="form.errors.username" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="email" :value="__('Correo')" />
                            <TextInput id="email" v-model="form.email" name="email" type="email" class="mt-1 block w-full" autocomplete="email" />
                            <p class="mt-1 text-xs text-slate-500">{{ __('Opcional. Solo se usa para recuperar la contraseña por correo.') }}</p>
                            <InputError :message="form.errors.email" class="mt-2" />
                        </div>

                        <div>
                            <InputLabel for="role" :value="__('Rol')" />
                            <select id="role" v-model="form.role" name="role" class="field-input mt-1" required :disabled="user?.isMe">
                                <option value="" disabled>{{ __('Elige un rol') }}</option>
                                <option v-for="name in roles" :key="name" :value="name">{{ name }}</option>
                            </select>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ user?.isMe ? __('No puedes cambiar tu propio rol.') : __('Define qué secciones puede ver y editar. Los roles se configuran en Sistema → Roles.') }}
                            </p>
                            <InputError :message="form.errors.role" class="mt-2" />
                        </div>

                        <div v-if="!user" class="flex gap-3 rounded-xl border border-emerald-100 bg-emerald-50/60 p-4 text-sm text-emerald-800">
                            <AdminIcon name="key" class="h-5 w-5 shrink-0" />
                            <div>
                                <p>{{ __('El sistema generará una clave temporal para que se la entregues. Al entrar por primera vez, le pedirá elegir su propia contraseña.') }}</p>
                                <label v-if="form.email" class="mt-3 flex items-center gap-2 font-medium">
                                    <Checkbox v-model="form.send_email" />
                                    {{ __('Enviarle la clave temporal a :email', { email: form.email }) }}
                                </label>
                            </div>
                        </div>

                    </div>

                    <div class="mt-6 flex justify-end">
                        <PrimaryButton :disabled="form.processing">{{ user ? __('Actualizar') : __('Crear y generar clave') }}</PrimaryButton>
                    </div>
                </form>
            </div>

            <div v-if="user && can('users.password')" class="card mt-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900">
                        {{ __('Clave temporal') }}
                        <span v-if="user.pendingPassword" class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">{{ __('Pendiente de cambio') }}</span>
                    </h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Si olvidó su contraseña, genera una nueva clave temporal. Al entrar le pedirá cambiarla.') }}</p>
                </div>
                <button type="button" class="btn-secondary shrink-0 !px-4 !py-2 text-sm" @click="resetModal?.open(user, resetPassword.url(user.id))">
                    <AdminIcon name="key" class="h-4 w-4" />
                    {{ __('Generar clave temporal') }}
                </button>
            </div>
        </div>

        <ResetPasswordModal ref="resetModal" />
    </AdminLayout>
</template>
