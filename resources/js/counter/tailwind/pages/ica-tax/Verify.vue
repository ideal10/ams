<script setup lang="ts">
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import AppCard from '@/counter/tailwind/components/AppCard.vue';
import { formatCurrency } from '@/counter/formatting';
import type { IcaVerification } from '@/counter/types/IcaTax';

defineProps<{ declaration: IcaVerification | null }>();
</script>

<template>
    <Layout title="Verificación de declaración">
        <PageContainer narrow>
            <h1 class="ct-heading tw:mb-6">Verificación de declaración de industria y comercio</h1>
            <AppCard v-if="declaration" :title="`Declaración ${declaration.number ?? ''}`" icon="patch-check">
                <div class="tw:mb-3 tw:rounded-lg tw:p-3 tw:text-sm" :class="declaration.is_in_force ? 'tw:bg-emerald-50 tw:text-emerald-800' : 'tw:bg-amber-50 tw:text-amber-800'">
                    {{ declaration.is_in_force ? 'Es la declaración vigente.' : (declaration.is_voided ? 'Esta declaración fue anulada.' : 'Esta declaración fue corregida por una posterior.') }}
                </div>
                <dl class="tw:grid tw:grid-cols-12 tw:gap-y-1 tw:text-sm">
                    <dt class="tw:col-span-5 tw:font-semibold">Formulario</dt><dd class="tw:col-span-7">{{ declaration.form_type }} v{{ declaration.version }}</dd>
                    <dt class="tw:col-span-5 tw:font-semibold">Año / periodo</dt><dd class="tw:col-span-7">{{ declaration.fiscal_year }}<span v-if="declaration.period"> / {{ declaration.period }}</span></dd>
                    <dt class="tw:col-span-5 tw:font-semibold">Contribuyente</dt><dd class="tw:col-span-7">{{ declaration.taxpayer_name }} ({{ declaration.taxpayer_identification }})</dd>
                    <dt class="tw:col-span-5 tw:font-semibold">Presentada</dt><dd class="tw:col-span-7">{{ declaration.filed_on }}</dd>
                    <dt class="tw:col-span-5 tw:font-semibold">Total a pagar</dt><dd class="tw:col-span-7">{{ formatCurrency(Number(declaration.total_payable)) }}</dd>
                    <dt class="tw:col-span-5 tw:font-semibold">Estado</dt><dd class="tw:col-span-7">{{ declaration.status_label }}</dd>
                </dl>
            </AppCard>
            <AppCard v-else title="No encontrada" icon="x-octagon">
                <p>El código no corresponde a ninguna declaración presentada en esta entidad.</p>
            </AppCard>
        </PageContainer>
    </Layout>
</template>
