<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import AppCard from '@/counter/tailwind/components/AppCard.vue';
import BackLink from '@/counter/tailwind/components/BackLink.vue';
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
            <div class="tw:mb-3"><BackLink :href="index().url">Industria y Comercio</BackLink></div>
            <div class="tw:mb-6 tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-3">
                <div>
                    <span class="ct-kicker">{{ taxpayer.identification_number }}</span>
                    <h1 class="ct-heading tw:mb-1">{{ taxpayer.name }}</h1>
                    <p class="tw:text-slate-500">{{ taxpayer.commercial_name }} · {{ taxpayer.regime_label }} · {{ taxpayer.status_label }} · Usted actúa como {{ taxpayer.role }}</p>
                </div>
                <Link :href="create(taxpayer.id)" class="ct-btn ct-btn-primary">Nueva declaración</Link>
            </div>

            <AppCard title="Declaraciones" icon="file-earmark-text">
                <div class="ct-table-wrapper">
                    <table class="ct-table">
                        <thead>
                            <tr>
                                <th>Formulario</th>
                                <th>Año / periodo</th>
                                <th>Número</th>
                                <th>Estado</th>
                                <th class="tw:text-right">Total</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="declaration in declarations" :key="declaration.id">
                                <td>{{ declaration.form_type }}</td>
                                <td>{{ declaration.fiscal_year }}<span v-if="declaration.period"> / {{ declaration.period }}</span></td>
                                <td>{{ declaration.number ?? '—' }} <span class="tw:text-sm tw:text-slate-500">v{{ declaration.version }}</span></td>
                                <td>{{ declaration.status_label }}<span v-if="declaration.open_slip" class="tw:ml-1 tw:rounded tw:bg-emerald-50 tw:px-2 tw:text-xs tw:text-emerald-700">Recibo {{ declaration.open_slip }}</span></td>
                                <td class="tw:text-right">{{ formatCurrency(Number(declaration.total_payable)) }}</td>
                                <td class="tw:text-right"><Link :href="show(declaration.id)" class="ct-btn ct-btn-outline ct-btn-sm">Ver</Link></td>
                            </tr>
                            <tr v-if="declarations.length === 0">
                                <td colspan="6" class="tw:text-sm tw:text-slate-500">Sin declaraciones.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </AppCard>
        </PageContainer>
    </Layout>
</template>
