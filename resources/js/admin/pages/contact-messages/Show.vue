<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { destroy, index, toggleRead } from '@/actions/App/Http/Controllers/ContactMessageController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import BackLink from '@/admin/components/BackLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import PolicyLifetime from '@/admin/components/PolicyLifetime.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { PolicyLifetimeData } from '@/admin/types/components';

/** See ContactMessageController::show(); opening it marks it read. */
interface ContactMessage {
    id: number;
    name: string;
    organization: string;
    phone: string;
    email: string;
    message: string | null;
    date: string | null;
    ip: string | null;
    userAgent: string | null;
    mailto: string;
    tel: string;
    whatsapp: string | null;
}

/** The data policy version accepted: when, from where, and its exact text. */
interface Consent extends PolicyLifetimeData {
    acceptedAt: string | null;
    ip: string | null;
    html: string;
}

defineProps<{
    message: ContactMessage;
    /** null: sent before the form asked for consent. */
    consent: Consent | null;
}>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
const showPolicy = ref(false);
const markUnread = (message: ContactMessage): void => router.patch(toggleRead.url(message.id));
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Mensaje de :name', { name: message.name })" />
        </template>

        <BackLink :href="index.url()" />

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="card">
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Mensaje') }}</p>
                <p v-if="message.message" class="mt-3 whitespace-pre-line break-words text-slate-800">{{ message.message }}</p>
                <p v-else class="mt-3 italic text-slate-400">{{ __('Sin mensaje: solo dejó sus datos de contacto.') }}</p>
                <p class="mt-6 text-xs text-slate-400">{{ message.date }}<template v-if="message.ip"> · {{ message.ip }}</template></p>

                <div class="mt-6 border-t border-slate-100 pt-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Autorización de tratamiento de datos') }}</p>
                    <template v-if="consent">
                        <p class="mt-2 text-sm text-slate-700">
                            {{ consent.ip
                                ? __('Aceptó la política de datos versión :number el :date desde la IP :ip.', { number: consent.number, date: consent.acceptedAt ?? '', ip: consent.ip })
                                : __('Aceptó la política de datos versión :number el :date.', { number: consent.number, date: consent.acceptedAt ?? '' }) }}
                        </p>
                        <div class="mt-3 rounded-xl bg-slate-50 p-4 text-sm">
                            <PolicyLifetime :policy="consent" />
                        </div>
                        <button type="button" class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-emerald-700 hover:underline" :aria-expanded="showPolicy ? 'true' : 'false'" @click="showPolicy = !showPolicy">
                            <span :class="['transition', showPolicy && 'rotate-180']"><AdminIcon name="chevron-down" class="h-4 w-4" /></span>
                            {{ showPolicy ? __('Ocultar el texto que aceptó') : __('Ver el texto que aceptó') }}
                        </button>
                        <article v-show="showPolicy" class="component-prose mt-3 max-h-[32rem] overflow-y-auto rounded-xl border border-slate-200 p-5" v-html="consent.html"></article>
                    </template>
                    <p v-else class="mt-2 text-sm text-slate-500">{{ __('Este mensaje llegó antes de que el formulario pidiera la autorización de datos.') }}</p>
                </div>
            </div>

            <div class="space-y-4">
                <dl class="card space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Nombre') }}</dt>
                        <dd class="mt-0.5 text-slate-900">{{ message.name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Entidad') }}</dt>
                        <dd class="mt-0.5 text-slate-900">{{ message.organization }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Teléfono') }}</dt>
                        <dd class="mt-0.5"><a :href="message.tel" class="text-slate-900 hover:text-emerald-700 hover:underline">{{ message.phone }}</a></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Correo') }}</dt>
                        <dd class="mt-0.5 break-all"><a :href="message.mailto" class="text-slate-900 hover:text-emerald-700 hover:underline">{{ message.email }}</a></dd>
                    </div>
                </dl>

                <div class="flex flex-col gap-2">
                    <a :href="message.mailto" class="btn-primary justify-center !py-2.5">{{ __('Responder por correo') }}</a>
                    <a v-if="message.whatsapp" :href="message.whatsapp" target="_blank" rel="noopener" class="btn-secondary justify-center !py-2.5">{{ __('Escribir por WhatsApp') }}</a>
                </div>

                <div class="flex justify-end gap-1">
                    <button v-if="can('contact-messages.update')" type="button" class="btn-icon" :title="__('Marcar como no leído')" @click="markUnread(message)">
                        <AdminIcon name="eye-slash" class="h-4 w-4" />
                        <span class="sr-only">{{ __('Marcar como no leído') }}</span>
                    </button>
                    <button v-if="can('contact-messages.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(message.id))">
                        <AdminIcon name="trash" class="h-4 w-4" />
                        <span class="sr-only">{{ __('Eliminar') }}</span>
                    </button>
                </div>
            </div>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este mensaje?')" />
    </AdminLayout>
</template>
