<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import Seo from '@/site/components/Seo.vue';
import ArrowRightIcon from '@/site/components/icons/ArrowRightIcon.vue';
import PhoneIcon from '@/site/components/icons/PhoneIcon.vue';
import PinIcon from '@/site/components/icons/PinIcon.vue';
import WhatsappIcon from '@/site/components/icons/WhatsappIcon.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';
import type { SitePageProps, SitePhone } from '@/site/types/SitePageProps';
import { store } from '@/routes/site/contact';

defineProps<{ phones: SitePhone[] }>();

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
const form = useForm({ nombre: '', apellido: '', entidad: '', telefono: '', email: '', message: '', website: '' });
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

                    <form :action="action" method="POST" class="rounded-2xl border border-slate-100 bg-white p-7 shadow-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="submit">
                        <p v-if="page.props.flash.success" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">{{ page.props.flash.success }}</p>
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
