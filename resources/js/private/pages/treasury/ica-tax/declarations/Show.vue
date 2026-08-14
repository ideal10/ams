<script setup lang="ts">
import Layout from '@/private/layouts/IcaTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { formatCurrency, formatFloat } from '@/private/formatting';
import type { Declaration } from '@/private/types/treasury/ica-tax/Declaration';

const { declaration } = defineProps<{ declaration: Declaration }>();
</script>

<template>
    <Layout :title="`Declaración ICA ${declaration.fiscal_year}`">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <div class="card mb-3">
            <div class="card-header">Contribuyente</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Identificación</dt>
                    <dd class="col-sm-8">{{ declaration.taxpayer_identification_number }}</dd>
                    <dt class="col-sm-4">Vigencia</dt>
                    <dd class="col-sm-8">{{ declaration.fiscal_year }}</dd>
                    <dt class="col-sm-4">Modo de cálculo</dt>
                    <dd class="col-sm-8">{{ declaration.calculation_mode === 'automatic' ? 'Automático' : 'Manual' }}</dd>
                    <dt class="col-sm-4">Piso de tarifa mínima aplicado</dt>
                    <dd class="col-sm-8">{{ declaration.minimum_wage_floor_applied ? 'Sí' : 'No' }}</dd>
                </dl>
            </div>
        </div>

        <div v-if="declaration.taxable_base" class="card mb-3">
            <div class="card-header">Base Gravable</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-6">Total ingresos país</dt>
                    <dd class="col-sm-6 text-end">{{ formatCurrency(declaration.taxable_base.gross_income) }}</dd>
                    <dt class="col-sm-6">Ingresos fuera del municipio</dt>
                    <dd class="col-sm-6 text-end">{{ formatCurrency(declaration.taxable_base.income_outside_municipality) }}</dd>
                    <dt class="col-sm-6">Total ingresos gravables</dt>
                    <dd class="col-sm-6 text-end fw-bold">{{ formatCurrency(declaration.taxable_base.taxable_base) }}</dd>
                </dl>
            </div>
        </div>

        <div v-if="declaration.activity_details?.length" class="card mb-3">
            <div class="card-header">Actividades Gravadas</div>
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>CIIU</th>
                        <th class="text-end">Ingreso</th>
                        <th class="text-end">Tarifa (x mil)</th>
                        <th class="text-end">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="detail in declaration.activity_details" :key="detail.id">
                        <td>{{ detail.economic_activity?.code }} — {{ detail.economic_activity?.name }}</td>
                        <td class="text-end">{{ formatCurrency(detail.income) }}</td>
                        <td class="text-end">{{ formatFloat(detail.rate) }}</td>
                        <td class="text-end">{{ formatCurrency(detail.value) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="declaration.sanctions?.length" class="card mb-3">
            <div class="card-header">Sanciones</div>
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>Sanción</th>
                        <th class="text-end">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="sanction in declaration.sanctions" :key="sanction.id">
                        <td>{{ sanction.sanction?.name }}</td>
                        <td class="text-end">{{ formatCurrency(sanction.value) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <div class="card-header">Liquidación</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-8">Impuesto de industria y comercio</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.industria_tax_value) }}</dd>
                    <dt class="col-sm-8">Avisos y tableros</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.billboard_tax_value) }}</dd>
                    <dt class="col-sm-8">Sobretasa bomberil</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.fire_department_surcharge_value) }}</dd>
                    <dt class="col-sm-8">Sanciones</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.sanctions_value) }}</dd>
                    <dt class="col-sm-8">Total impuesto a cargo</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.total_tax_due) }}</dd>
                    <dt class="col-sm-8">Valor a pagar</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.amount_to_pay) }}</dd>
                    <dt class="col-sm-8">Descuento pronto pago ({{ formatFloat(declaration.discount_percentage) }}%)</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.prompt_payment_discount_value) }}</dd>
                    <dt class="col-sm-8">Interés de mora ({{ formatFloat(declaration.interest_percentage) }}%)</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.late_payment_interest_value) }}</dd>
                    <dt class="col-sm-8">Total a pagar</dt>
                    <dd class="col-sm-4 text-end">{{ formatCurrency(declaration.total_payable) }}</dd>
                    <dt class="col-sm-8 fw-bold">Total con pago voluntario</dt>
                    <dd class="col-sm-4 text-end fw-bold">{{ formatCurrency(declaration.total) }}</dd>
                </dl>
            </div>
        </div>
    </Layout>
</template>
