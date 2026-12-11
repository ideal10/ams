<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Seo from '@/site/components/Seo.vue';
import ArrowRightIcon from '@/shared/ideal10/icons/ArrowRightIcon.vue';
import PhoneIcon from '@/shared/ideal10/icons/PhoneIcon.vue';
import PinIcon from '@/shared/ideal10/icons/PinIcon.vue';
import WhatsappIcon from '@/shared/ideal10/icons/WhatsappIcon.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';
import type { SitePageProps, SitePhone } from '@/site/types/SitePageProps';
import { privacyPolicy } from '@/routes/site';
import { store } from '@/routes/site/contact';

const props = defineProps<{
    phones: SitePhone[];
    /** When the page was opened, signed (App\Site\Support\ContactSpamFilter). */
    formToken: string;
    /**
     * The data policy in force, to accept. Without one (none published yet,
     * or the last one withdrawn) the form is closed: no data without consent.
     */
    privacyVersion: number | null;
}>();

const page = usePage<SitePageProps>();

type FieldName = 'nombre' | 'apellido' | 'entidad' | 'telefono' | 'email';

const formFields: { id: string; name: FieldName; label: string; type: string; placeholder: string; wide?: boolean }[] = [
    { id: 'first_name', name: 'nombre', label: 'Nombre', type: 'text', placeholder: 'Tu nombre' },
    { id: 'last_name', name: 'apellido', label: 'Apellido', type: 'text', placeholder: 'Tu apellido' },
    { id: 'company', name: 'entidad', label: 'Entidad', type: 'text', placeholder: 'Nombre de la entidad' },
    { id: 'phone', name: 'telefono', label: 'Teléfono', type: 'tel', placeholder: '320 000 0000' },
    { id: 'email', name: 'email', label: 'Correo electrónico', type: 'email', placeholder: 'correo@entidad.gov.co', wide: true },
];

// `website` is a honeypot: hidden from people, filled in by spam bots.
// form.reset() keeps form_token: it goes back to its initial value.
const form = useForm({
    nombre: '',
    apellido: '',
    entidad: '',
    telefono: '',
    email: '',
    message: '',
    website: '',
    form_token: props.formToken,
    privacy: false,
    privacy_version: props.privacyVersion,
});
// Set by the server only: the form is closed, or too many messages were sent.
const formError = computed(() => (form.errors as Record<string, string | undefined>).form);
const action = store.url();

function submit(): void {
    form.submit(store(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <Seo title="Contacto" />

    <SiteLayout>
        <section class="section-hero">
            <div class="container-page">
                <div class="mb-12 max-w-2xl">
                    <p class="kicker">Contacto</p>
                    <h1 class="heading-page">Hablemos de las necesidades de tu entidad.</h1>
                    <p class="lead-lg">Cuéntanos qué proceso necesitas fortalecer y nuestro equipo te contactará para orientar la mejor ruta de soporte o implementación.</p>
                </div>

                <div class="grid gap-10 lg:grid-cols-[.65fr_1.35fr]">
                    <div class="space-y-4" data-reveal-stagger>
                        <a v-for="phone in phones" :key="phone.id" :href="phone.href" class="group flex items-center gap-4 rounded-2xl border border-emerald-100 bg-emerald-50 p-5 transition duration-300 ease-out hover:-translate-y-0.5 hover:border-emerald-200 hover:bg-emerald-100 hover:shadow-md dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white transition duration-300 ease-out group-hover:scale-110 group-hover:rotate-6">
                                <WhatsappIcon v-if="phone.isWhatsapp" />
                                <PhoneIcon v-else />
                            </div>
                            <div>
                                <p class="text-xs font-bold uppercase tracking-widest text-emerald-600 dark:text-emerald-400">{{ phone.label }}</p>
                                <p class="mt-0.5 font-semibold text-slate-900 dark:text-white">{{ phone.number }}</p>
                            </div>
                        </a>

                        <div class="flex items-center gap-4 rounded-2xl border border-slate-100 bg-slate-50 p-5 dark:border-slate-800 dark:bg-slate-900">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300"><PinIcon /></div>
                            <div>
                                <p class="text-xs font-bold uppercase tracking-widest text-slate-500 dark:text-slate-400">Ubicación</p>
                                <p class="mt-0.5 font-semibold text-slate-900 dark:text-white">Villavicencio, Meta</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="!privacyVersion" class="flex flex-col justify-center rounded-2xl border border-amber-200 bg-amber-50 p-7 dark:border-amber-900 dark:bg-slate-900" role="status">
                        <p class="text-lg font-bold text-slate-900 dark:text-white">El formulario no está disponible en este momento.</p>
                        <p class="mt-2 text-slate-600 dark:text-slate-300">Mientras tanto, escríbenos por WhatsApp o llámanos a cualquiera de los números de contacto. Con gusto te atendemos.</p>
                    </div>

                    <form v-else :action="action" method="POST" class="rounded-2xl border border-slate-100 bg-white p-7 shadow-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="submit">
                        <p v-if="page.props.flash.success" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">{{ page.props.flash.success }}</p>
                        <p v-if="formError" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800" role="alert">{{ formError }}</p>
                        <div class="absolute -left-[9999px]" aria-hidden="true">
                            <label for="website">Sitio web</label>
                            <input id="website" v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>
                        <div class="grid gap-5 md:grid-cols-2">
                            <div v-for="f in formFields" :key="f.id" :class="f.wide ? 'md:col-span-2' : undefined">
                                <label :for="f.id" class="field-label">{{ f.label }}</label>
                                <input v-model="form[f.name]" :type="f.type" :name="f.name" :id="f.id" :placeholder="f.placeholder" class="field-input" required>
                                <p v-if="form.errors[f.name]" class="mt-1.5 text-sm text-red-600">{{ form.errors[f.name] }}</p>
                            </div>
                        </div>
                        <div class="mt-5">
                            <label for="message" class="field-label">Mensaje</label>
                            <textarea id="message" v-model="form.message" name="message" rows="5" placeholder="Describe brevemente el proceso o solicitud..." class="field-input"></textarea>
                            <p v-if="form.errors.message" class="mt-1.5 text-sm text-red-600">{{ form.errors.message }}</p>
                        </div>
                        <div class="mt-5">
                            <label for="privacy" class="flex items-start gap-3 text-sm text-slate-600 dark:text-slate-300">
                                <input id="privacy" v-model="form.privacy" type="checkbox" name="privacy" value="1" class="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" required>
                                <span>
                                    Autorizo a IDEAL 10 S.A.S. a tratar mis datos personales para responder mi solicitud, conforme a la
                                    <a :href="privacyPolicy.url()" target="_blank" rel="noopener" class="font-semibold text-emerald-700 underline hover:text-emerald-800 dark:text-emerald-400">Política de tratamiento de datos personales</a>
                                    (Ley 1581 de 2012).
                                </span>
                            </label>
                            <p v-if="form.errors.privacy" class="mt-1.5 text-sm text-red-600">{{ form.errors.privacy }}</p>
                            <p v-if="form.errors.privacy_version" class="mt-1.5 text-sm text-red-600">No pudimos verificar la versión de la política de datos. Recarga la página e inténtalo de nuevo.</p>
                        </div>
                        <div class="mt-6 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                            <p class="text-xs text-slate-400 dark:text-slate-500">Responderemos en las próximas 24 horas hábiles.</p>
                            <button type="submit" class="btn-primary px-6 py-3" :disabled="form.processing">Enviar solicitud <ArrowRightIcon /></button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </SiteLayout>
</template>
