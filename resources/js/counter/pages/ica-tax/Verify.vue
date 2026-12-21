<script setup lang="ts">
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
import { formatCurrency } from '@/counter/formatting';
import type { IcaVerification } from '@/counter/types/IcaTax';

defineProps<{ declaration: IcaVerification | null }>();
</script>

<template>
    <Layout title="Verificación de declaración">
        <PageContainer narrow>
            <h1 class="heading-section mb-4">Verificación de declaración de industria y comercio</h1>
            <AppCard v-if="declaration" :title="`Declaración ${declaration.number ?? ''}`" icon="patch-check">
                <div class="alert small" :class="declaration.is_in_force ? 'alert-success' : 'alert-warning'">
                    {{ declaration.is_in_force ? 'Es la declaración vigente.' : (declaration.is_voided ? 'Esta declaración fue anulada.' : 'Esta declaración fue corregida por una posterior.') }}
                </div>
                <dl class="row small mb-0">
                    <dt class="col-5">Formulario</dt><dd class="col-7">{{ declaration.form_type }} v{{ declaration.version }}</dd>
                    <dt class="col-5">Año / periodo</dt><dd class="col-7">{{ declaration.fiscal_year }}<span v-if="declaration.period"> / {{ declaration.period }}</span></dd>
                    <dt class="col-5">Contribuyente</dt><dd class="col-7">{{ declaration.taxpayer_name }} ({{ declaration.taxpayer_identification }})</dd>
                    <dt class="col-5">Presentada</dt><dd class="col-7">{{ declaration.filed_on }}</dd>
                    <dt class="col-5">Total a pagar</dt><dd class="col-7">{{ formatCurrency(Number(declaration.total_payable)) }}</dd>
                    <dt class="col-5">Estado</dt><dd class="col-7">{{ declaration.status_label }}</dd>
                </dl>
            </AppCard>
            <AppCard v-else title="No encontrada" icon="x-octagon">
                <p class="mb-0">El código no corresponde a ninguna declaración presentada en esta entidad.</p>
            </AppCard>
        </PageContainer>
    </Layout>
</template>
