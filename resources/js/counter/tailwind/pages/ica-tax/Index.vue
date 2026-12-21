<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import AppCard from '@/counter/tailwind/components/AppCard.vue';
import { createRegistration, link, show } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalController';
import type { IcaPortalOption, IcaPortalRequestRow, IcaPortalTaxpayer } from '@/counter/types/IcaTax';

const props = defineProps<{
    taxpayers: IcaPortalTaxpayer[];
    requests: IcaPortalRequestRow[];
    roles: IcaPortalOption[];
}>();

const title = 'Industria y Comercio';

const form = useForm({ identification_number: '', access_code: '', role: props.roles[0]?.value ?? 'taxpayer' });
</script>

<template>
    <Layout :title>
        <PageContainer>
            <span class="ct-kicker">Industria y Comercio</span>
            <h1 class="ct-heading tw:mb-2">Declare y pague en línea</h1>
            <p class="ct-lead tw:mb-6">Presente la declaración de industria y comercio, fírmela y genere el recibo de pago sin ir a la ventanilla.</p>

            <div class="tw:grid tw:gap-6 tw:lg:grid-cols-12">
                <div class="tw:lg:col-span-7">
                    <AppCard title="Contribuyentes que usted representa" icon="shop">
                        <div v-if="taxpayers.length === 0" class="tw:text-sm tw:text-slate-500">Todavía no está vinculado a ningún contribuyente.</div>
                        <div v-for="taxpayer in taxpayers" :key="taxpayer.id" class="tw:flex tw:items-center tw:justify-between tw:border-b tw:border-slate-100 tw:py-2">
                            <div>
                                <div class="tw:font-semibold">{{ taxpayer.name }}</div>
                                <div class="tw:text-sm tw:text-slate-500">{{ taxpayer.identification_number }} · {{ taxpayer.role }}</div>
                            </div>
                            <Link :href="show(taxpayer.id)" class="ct-btn ct-btn-primary ct-btn-sm">Abrir</Link>
                        </div>
                    </AppCard>

                    <AppCard v-if="requests.length" title="Sus solicitudes de inscripción" icon="hourglass-split" class="tw:mt-6">
                        <div v-for="request in requests" :key="request.id" class="tw:border-b tw:border-slate-100 tw:py-2 tw:text-sm">
                            <span class="tw:font-semibold">{{ request.identification }} — {{ request.name }}</span>
                            <span class="tw:ml-2 tw:rounded tw:bg-emerald-50 tw:px-2 tw:text-xs tw:text-emerald-700">{{ request.status_label }}</span>
                            <div v-if="request.review_note" class="tw:text-slate-500">{{ request.review_note }}</div>
                        </div>
                    </AppCard>
                </div>

                <div class="tw:lg:col-span-5">
                    <AppCard title="Vincular un contribuyente" icon="key">
                        <p class="tw:text-sm tw:text-slate-500">Use el código de acceso que la tesorería entregó al contribuyente.</p>
                        <form novalidate @submit.prevent="form.post(link.url(), { preserveScroll: true })">
                            <div class="tw:mb-2">
                                <label class="ct-label" for="link-identification">NIT o cédula del contribuyente</label>
                                <input id="link-identification" v-model="form.identification_number" class="ct-input" :class="{ 'ct-input-invalid': form.errors.identification_number }" autocomplete="off">
                                <div v-if="form.errors.identification_number" class="ct-field-error">{{ form.errors.identification_number }}</div>
                            </div>
                            <div class="tw:mb-2">
                                <label class="ct-label" for="link-code">Código de acceso</label>
                                <input id="link-code" v-model="form.access_code" class="ct-input tw:uppercase" :class="{ 'ct-input-invalid': form.errors.access_code }" autocomplete="off" placeholder="XXXXX-XXXXX">
                                <div v-if="form.errors.access_code" class="ct-field-error">{{ form.errors.access_code }}</div>
                            </div>
                            <div class="tw:mb-3">
                                <label class="ct-label" for="link-role">Usted es</label>
                                <select id="link-role" v-model="form.role" class="ct-input">
                                    <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                                </select>
                            </div>
                            <button type="submit" class="ct-btn ct-btn-primary tw:w-full" :disabled="form.processing">Vincular</button>
                        </form>
                    </AppCard>

                    <AppCard title="¿Aún no está inscrito?" icon="person-plus" class="tw:mt-6">
                        <p class="tw:text-sm tw:text-slate-500">Solicite la inscripción en el registro de industria y comercio. La tesorería revisa los datos antes de aprobarla.</p>
                        <Link :href="createRegistration()" class="ct-btn ct-btn-outline tw:w-full">Solicitar inscripción</Link>
                    </AppCard>
                </div>
            </div>
        </PageContainer>
    </Layout>
</template>
