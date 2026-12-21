<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import AppCard from '@/counter/tailwind/components/AppCard.vue';
import BackLink from '@/counter/tailwind/components/BackLink.vue';
import { show as showTaxpayer } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalController';
import { edit, issueSlip, sign } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalDeclarationController';
import { declaration as downloadDeclaration, slip as downloadSlip } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalDocumentController';
import { formatCurrency } from '@/counter/formatting';
import type { IcaPortalDeclaration, IcaPortalTaxpayer } from '@/counter/types/IcaTax';

const props = defineProps<{
    taxpayer: IcaPortalTaxpayer;
    declaration: IcaPortalDeclaration;
    outstanding: string | null;
}>();

const signature = useForm({ password: '', accept: false });

function signDeclaration(): void {
    signature.post(sign.url(props.declaration.id), { preserveScroll: true, onFinish: () => signature.reset('password') });
}

function newSlip(): void {
    router.post(issueSlip.url(props.declaration.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Layout title="Declaración de industria y comercio">
        <PageContainer>
            <div class="tw:mb-3"><BackLink :href="showTaxpayer(taxpayer.id).url">{{ taxpayer.name }}</BackLink></div>
            <div class="tw:mb-6 tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-3">
                <div>
                    <span class="ct-kicker">{{ declaration.form_type }} · {{ declaration.fiscal_year }}<span v-if="declaration.period"> / {{ declaration.period }}</span></span>
                    <h1 class="ct-heading tw:mb-1">Declaración {{ declaration.number ?? '(borrador)' }} <span class="tw:text-sm tw:text-slate-500">v{{ declaration.version }}</span></h1>
                    <p class="tw:text-slate-500">{{ declaration.status_label }}<span v-if="declaration.filed_on"> el {{ declaration.filed_on }}</span></p>
                </div>
                <div class="tw:flex tw:gap-2">
                    <Link v-if="declaration.can_edit" :href="edit(declaration.id)" class="ct-btn ct-btn-outline">Editar</Link>
                    <a v-if="!declaration.is_draft" :href="downloadDeclaration(declaration.id).url" class="ct-btn ct-btn-outline" target="_blank" rel="noopener">Descargar PDF</a>
                </div>
            </div>

            <div class="tw:grid tw:gap-6 tw:lg:grid-cols-12">
                <div class="tw:lg:col-span-7">
                    <AppCard title="Renglones" icon="list-ol">
                        <div v-for="line in declaration.lines.filter((line) => Number(line.amount) !== 0)" :key="line.line" class="tw:flex tw:justify-between tw:border-b tw:border-slate-100 tw:py-1 tw:text-sm">
                            <span>{{ line.line }}. {{ line.label }}</span>
                            <span>{{ formatCurrency(Number(line.amount)) }}</span>
                        </div>
                        <div class="tw:flex tw:justify-between tw:pt-2 tw:font-bold">
                            <span>Total a pagar</span>
                            <span>{{ formatCurrency(Number(declaration.total_payable)) }}</span>
                        </div>
                    </AppCard>

                    <AppCard v-if="declaration.withholdings.length" title="Retenciones practicadas" icon="people" class="tw:mt-6">
                        <div v-for="row in declaration.withholdings" :key="row.identification + row.name" class="tw:flex tw:justify-between tw:border-b tw:border-slate-100 tw:py-1 tw:text-sm">
                            <span>{{ row.identification }} — {{ row.name }}</span>
                            <span>{{ formatCurrency(Number(row.amount)) }}</span>
                        </div>
                    </AppCard>
                </div>

                <div class="tw:lg:col-span-5">
                    <AppCard v-if="declaration.can_edit" title="Firmar y presentar" icon="pen">
                        <form novalidate @submit.prevent="signDeclaration">
                            <div class="tw:mb-3 tw:flex tw:gap-2">
                                <input id="accept" v-model="signature.accept" type="checkbox" class="ct-checkbox" :class="{ 'ct-input-invalid': signature.errors.accept }">
                                <label class="tw:text-sm" for="accept">Declaro bajo la gravedad del juramento que la información de esta declaración es veraz y completa.</label>
                                <div v-if="signature.errors.accept" class="ct-field-error">{{ signature.errors.accept }}</div>
                            </div>
                            <label class="ct-label" for="sign-password">Su contraseña del portal</label>
                            <input id="sign-password" v-model="signature.password" type="password" class="ct-input tw:mb-3" :class="{ 'ct-input-invalid': signature.errors.password }" autocomplete="current-password">
                            <div v-if="signature.errors.password" class="ct-field-error tw:mb-2">{{ signature.errors.password }}</div>
                            <button type="submit" class="ct-btn ct-btn-primary tw:w-full" :disabled="signature.processing">Firmar y presentar</button>
                        </form>
                    </AppCard>

                    <AppCard v-for="item in declaration.signatures" :key="item.signed_at" title="Firmada en línea" icon="patch-check" class="tw:mb-6">
                        <div class="tw:text-sm">{{ item.signer_name }} ({{ item.role }}) · {{ item.signed_at }}</div>
                    </AppCard>

                    <AppCard v-if="declaration.is_in_force" title="Pago" icon="credit-card">
                        <p class="tw:mb-2 tw:text-sm">Saldo pendiente: <strong>{{ formatCurrency(Number(outstanding ?? 0)) }}</strong></p>
                        <div v-for="slip in declaration.payment_slips" :key="slip.id" class="tw:flex tw:items-center tw:justify-between tw:border-b tw:border-slate-100 tw:py-1 tw:text-sm">
                            <span>Recibo {{ slip.number ?? '—' }} · {{ slip.status_label }} · vence {{ slip.expires_on }}</span>
                            <span>
                                {{ formatCurrency(Number(slip.total)) }}
                                <a v-if="slip.can_download" :href="downloadSlip(slip.id).url" class="tw:ml-2" target="_blank" rel="noopener">PDF</a>
                            </span>
                        </div>
                        <button v-if="Number(outstanding ?? 0) > 0" type="button" class="ct-btn ct-btn-primary tw:w-full tw:mt-3" @click="newSlip">Generar recibo de pago</button>
                        <p class="tw:mt-2 tw:text-sm tw:text-slate-500">Pague el recibo en los bancos y canales autorizados con su número o código de barras.</p>
                    </AppCard>
                </div>
            </div>
        </PageContainer>
    </Layout>
</template>
