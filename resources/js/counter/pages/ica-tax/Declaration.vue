<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
import BackLink from '@/counter/components/BackLink.vue';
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
            <div class="mb-3"><BackLink :href="showTaxpayer(taxpayer.id).url">{{ taxpayer.name }}</BackLink></div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <span class="kicker">{{ declaration.form_type }} · {{ declaration.fiscal_year }}<span v-if="declaration.period"> / {{ declaration.period }}</span></span>
                    <h1 class="heading-section mb-1">Declaración {{ declaration.number ?? '(borrador)' }} <span class="small text-muted-pub">v{{ declaration.version }}</span></h1>
                    <p class="text-muted-pub mb-0">{{ declaration.status_label }}<span v-if="declaration.filed_on"> el {{ declaration.filed_on }}</span></p>
                </div>
                <div class="d-flex gap-2">
                    <Link v-if="declaration.can_edit" :href="edit(declaration.id)" class="btn btn-outline-secondary">Editar</Link>
                    <a v-if="!declaration.is_draft" :href="downloadDeclaration(declaration.id).url" class="btn btn-outline-secondary" target="_blank" rel="noopener">Descargar PDF</a>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-7">
                    <AppCard title="Renglones" icon="list-ol">
                        <div v-for="line in declaration.lines.filter((line) => Number(line.amount) !== 0)" :key="line.line" class="d-flex justify-content-between small py-1 border-bottom">
                            <span>{{ line.line }}. {{ line.label }}</span>
                            <span>{{ formatCurrency(Number(line.amount)) }}</span>
                        </div>
                        <div class="d-flex justify-content-between fw-bold pt-2">
                            <span>Total a pagar</span>
                            <span>{{ formatCurrency(Number(declaration.total_payable)) }}</span>
                        </div>
                    </AppCard>

                    <AppCard v-if="declaration.withholdings.length" title="Retenciones practicadas" icon="people" class="mt-4">
                        <div v-for="row in declaration.withholdings" :key="row.identification + row.name" class="d-flex justify-content-between small py-1 border-bottom">
                            <span>{{ row.identification }} — {{ row.name }}</span>
                            <span>{{ formatCurrency(Number(row.amount)) }}</span>
                        </div>
                    </AppCard>
                </div>

                <div class="col-lg-5">
                    <AppCard v-if="declaration.can_edit" title="Firmar y presentar" icon="pen">
                        <form novalidate @submit.prevent="signDeclaration">
                            <div class="form-check mb-3">
                                <input id="accept" v-model="signature.accept" type="checkbox" class="form-check-input" :class="{ 'is-invalid': signature.errors.accept }">
                                <label class="form-check-label small" for="accept">Declaro bajo la gravedad del juramento que la información de esta declaración es veraz y completa.</label>
                                <div v-if="signature.errors.accept" class="invalid-feedback">{{ signature.errors.accept }}</div>
                            </div>
                            <label class="form-label small" for="sign-password">Su contraseña del portal</label>
                            <input id="sign-password" v-model="signature.password" type="password" class="form-control mb-3" :class="{ 'is-invalid': signature.errors.password }" autocomplete="current-password">
                            <div v-if="signature.errors.password" class="invalid-feedback d-block mb-2">{{ signature.errors.password }}</div>
                            <button type="submit" class="btn btn-emerald w-100" :disabled="signature.processing">Firmar y presentar</button>
                        </form>
                    </AppCard>

                    <AppCard v-for="item in declaration.signatures" :key="item.signed_at" title="Firmada en línea" icon="patch-check" class="mb-4">
                        <div class="small">{{ item.signer_name }} ({{ item.role }}) · {{ item.signed_at }}</div>
                    </AppCard>

                    <AppCard v-if="declaration.is_in_force" title="Pago" icon="credit-card">
                        <p class="small mb-2">Saldo pendiente: <strong>{{ formatCurrency(Number(outstanding ?? 0)) }}</strong></p>
                        <div v-for="slip in declaration.payment_slips" :key="slip.id" class="d-flex justify-content-between align-items-center small py-1 border-bottom">
                            <span>Recibo {{ slip.number ?? '—' }} · {{ slip.status_label }} · vence {{ slip.expires_on }}</span>
                            <span>
                                {{ formatCurrency(Number(slip.total)) }}
                                <a v-if="slip.can_download" :href="downloadSlip(slip.id).url" class="ms-2" target="_blank" rel="noopener">PDF</a>
                            </span>
                        </div>
                        <button v-if="Number(outstanding ?? 0) > 0" type="button" class="btn btn-emerald w-100 mt-3" @click="newSlip">Generar recibo de pago</button>
                        <p class="small text-muted-pub mt-2 mb-0">Pague el recibo en los bancos y canales autorizados con su número o código de barras.</p>
                    </AppCard>
                </div>
            </div>
        </PageContainer>
    </Layout>
</template>
