<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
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
            <span class="kicker">Industria y Comercio</span>
            <h1 class="heading-section mb-2">Declare y pague en línea</h1>
            <p class="lead-pub mb-4">Presente la declaración de industria y comercio, fírmela y genere el recibo de pago sin ir a la ventanilla.</p>

            <div class="row g-4">
                <div class="col-lg-7">
                    <AppCard title="Contribuyentes que usted representa" icon="shop">
                        <div v-if="taxpayers.length === 0" class="text-muted-pub small">Todavía no está vinculado a ningún contribuyente.</div>
                        <div v-for="taxpayer in taxpayers" :key="taxpayer.id" class="d-flex align-items-center justify-content-between py-2 border-bottom">
                            <div>
                                <div class="fw-semibold">{{ taxpayer.name }}</div>
                                <div class="small text-muted-pub">{{ taxpayer.identification_number }} · {{ taxpayer.role }}</div>
                            </div>
                            <Link :href="show(taxpayer.id)" class="btn btn-sm btn-emerald">Abrir</Link>
                        </div>
                    </AppCard>

                    <AppCard v-if="requests.length" title="Sus solicitudes de inscripción" icon="hourglass-split" class="mt-4">
                        <div v-for="request in requests" :key="request.id" class="py-2 border-bottom small">
                            <span class="fw-semibold">{{ request.identification }} — {{ request.name }}</span>
                            <span class="badge-emerald ms-2">{{ request.status_label }}</span>
                            <div v-if="request.review_note" class="text-muted-pub">{{ request.review_note }}</div>
                        </div>
                    </AppCard>
                </div>

                <div class="col-lg-5">
                    <AppCard title="Vincular un contribuyente" icon="key">
                        <p class="small text-muted-pub">Use el código de acceso que la tesorería entregó al contribuyente.</p>
                        <form novalidate @submit.prevent="form.post(link.url(), { preserveScroll: true })">
                            <div class="mb-2">
                                <label class="form-label small" for="link-identification">NIT o cédula del contribuyente</label>
                                <input id="link-identification" v-model="form.identification_number" class="form-control" :class="{ 'is-invalid': form.errors.identification_number }" autocomplete="off">
                                <div v-if="form.errors.identification_number" class="invalid-feedback">{{ form.errors.identification_number }}</div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small" for="link-code">Código de acceso</label>
                                <input id="link-code" v-model="form.access_code" class="form-control text-uppercase" :class="{ 'is-invalid': form.errors.access_code }" autocomplete="off" placeholder="XXXXX-XXXXX">
                                <div v-if="form.errors.access_code" class="invalid-feedback">{{ form.errors.access_code }}</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small" for="link-role">Usted es</label>
                                <select id="link-role" v-model="form.role" class="form-select">
                                    <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-emerald w-100" :disabled="form.processing">Vincular</button>
                        </form>
                    </AppCard>

                    <AppCard title="¿Aún no está inscrito?" icon="person-plus" class="mt-4">
                        <p class="small text-muted-pub">Solicite la inscripción en el registro de industria y comercio. La tesorería revisa los datos antes de aprobarla.</p>
                        <Link :href="createRegistration()" class="btn btn-outline-secondary w-100">Solicitar inscripción</Link>
                    </AppCard>
                </div>
            </div>
        </PageContainer>
    </Layout>
</template>
