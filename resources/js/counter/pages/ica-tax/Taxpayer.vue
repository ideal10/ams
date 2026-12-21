<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
import BackLink from '@/counter/components/BackLink.vue';
import { index } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalController';
import { create, show } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalDeclarationController';
import { formatCurrency } from '@/counter/formatting';
import type { IcaPortalDeclarationRow, IcaPortalTaxpayer } from '@/counter/types/IcaTax';

defineProps<{
    taxpayer: IcaPortalTaxpayer;
    declarations: IcaPortalDeclarationRow[];
}>();
</script>

<template>
    <Layout :title="taxpayer.name">
        <PageContainer>
            <div class="mb-3"><BackLink :href="index().url">Industria y Comercio</BackLink></div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <span class="kicker">{{ taxpayer.identification_number }}</span>
                    <h1 class="heading-section mb-1">{{ taxpayer.name }}</h1>
                    <p class="text-muted-pub mb-0">{{ taxpayer.commercial_name }} · {{ taxpayer.regime_label }} · {{ taxpayer.status_label }} · Usted actúa como {{ taxpayer.role }}</p>
                </div>
                <Link :href="create(taxpayer.id)" class="btn btn-emerald">Nueva declaración</Link>
            </div>

            <AppCard title="Declaraciones" icon="file-earmark-text">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Formulario</th>
                                <th>Año / periodo</th>
                                <th>Número</th>
                                <th>Estado</th>
                                <th class="text-end">Total</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="declaration in declarations" :key="declaration.id">
                                <td>{{ declaration.form_type }}</td>
                                <td>{{ declaration.fiscal_year }}<span v-if="declaration.period"> / {{ declaration.period }}</span></td>
                                <td>{{ declaration.number ?? '—' }} <span class="small text-muted-pub">v{{ declaration.version }}</span></td>
                                <td>{{ declaration.status_label }}<span v-if="declaration.open_slip" class="badge-emerald ms-1">Recibo {{ declaration.open_slip }}</span></td>
                                <td class="text-end">{{ formatCurrency(Number(declaration.total_payable)) }}</td>
                                <td class="text-end"><Link :href="show(declaration.id)" class="btn btn-sm btn-outline-secondary">Ver</Link></td>
                            </tr>
                            <tr v-if="declarations.length === 0">
                                <td colspan="6" class="text-muted-pub small">Sin declaraciones.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </AppCard>
        </PageContainer>
    </Layout>
</template>
