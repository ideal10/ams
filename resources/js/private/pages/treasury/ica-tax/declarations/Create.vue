<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import IcaTax from '@/private/layouts/IcaTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import SelectInput from '@/private/components/forms/inputs/SelectInput.vue';
import TaxpayerPicker from '@/private/components/treasury/ica-tax/TaxpayerPicker.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/DeclarationController';
import type { ICATaxEconomicActivity } from '@/private/types/treasury/settings/ICATaxEconomicActivity';
import type { ICATaxSanction } from '@/private/types/treasury/settings/ICATaxSanction';

const props = defineProps<{
    economicActivities: ICATaxEconomicActivity[];
    sanctions: ICATaxSanction[];
    minimumWageFloor: number | null;
}>();

const activityOptions = props.economicActivities.map((a) => ({ value: a.id!, label: `${a.code} — ${a.name}` }));
const sanctionOptions = props.sanctions.map((s) => ({ value: s.id!, label: s.name }));

const modeOptions = [
    { value: 'automatic', label: 'Automático' },
    { value: 'manual', label: 'Manual' },
];

const form = useForm({
    fiscal_year: new Date().getFullYear(),
    taxpayer_identification_number: null as string | null,
    calculation_mode: 'automatic' as 'automatic' | 'manual',
    minimum_wage_floor: props.minimumWageFloor ?? 0,

    taxable_base: {
        gross_income: 0,
        income_outside_municipality: 0,
        returns_rebates_discounts: 0,
        export_income: 0,
        fixed_asset_sales_income: 0,
        excluded_income: 0,
        exempt_income: 0,
    },
    activities: [] as { economic_activity_id: number | null; income: number | null }[],

    billboard_enabled: true,
    fire_department_enabled: false,

    discount_percentage: null as number | null,
    discount_industria: false,
    discount_billboard: false,
    discount_fire_department: false,

    interest_percentage: null as number | null,
    interest_industria: false,
    interest_billboard: false,
    interest_fire_department: false,

    sanctions: [] as { sanction_id: number | null; value: number | null }[],

    additional_financial_units_value: 0,
    security_surcharge_value: 0,
    exemption_value: 0,
    withholdings_value: 0,
    self_withholdings_value: 0,
    prior_year_advance_value: 0,
    next_year_advance_value: 0,
    prior_favor_balance_value: 0,
    voluntary_payment_value: 0,

    manual_values: {
        industria_value: 0,
        billboard_value: 0,
        fire_department_value: 0,
    },
});

function addActivity() {
    form.activities.push({ economic_activity_id: null, income: null });
}

function removeActivity(index: number) {
    form.activities.splice(index, 1);
}

function addSanction() {
    form.sanctions.push({ sanction_id: null, value: null });
}

function removeSanction(index: number) {
    form.sanctions.splice(index, 1);
}
</script>

<template>
    <FormPage :layout="IcaTax" title="Nueva Declaración ICA" :form="form" @submit="form.post(store().url)">
        <FormSection title="Contribuyente">
            <FormField id="taxpayer" label="Contribuyente" :error="form.errors.taxpayer_identification_number" required :span="2">
                <TaxpayerPicker v-model="form.taxpayer_identification_number"></TaxpayerPicker>
            </FormField>
            <FormField id="fiscal_year" label="Vigencia" :error="form.errors.fiscal_year" required>
                <NumberInput id="fiscal_year" v-model="form.fiscal_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="calculation_mode" label="Modo de cálculo" :error="form.errors.calculation_mode" required>
                <SelectInput id="calculation_mode" v-model="form.calculation_mode" :options="modeOptions"></SelectInput>
            </FormField>
            <FormField id="minimum_wage_floor" label="Piso mínimo ICA" :error="form.errors.minimum_wage_floor" required
                       hint="Valor mínimo municipal configurado para la vigencia, traído automáticamente de financiero. Verifique y ajuste si la vigencia no coincide con el valor vigente allí.">
                <NumberInput id="minimum_wage_floor" v-model="form.minimum_wage_floor" :min="0"></NumberInput>
            </FormField>
        </FormSection>

        <template v-if="form.calculation_mode === 'automatic'">
            <FormSection title="Base Gravable">
                <FormField id="gross_income" label="Total ingresos país" :error="form.errors['taxable_base.gross_income']" required>
                    <NumberInput id="gross_income" v-model="form.taxable_base.gross_income" :min="0"></NumberInput>
                </FormField>
                <FormField id="income_outside" label="Ingresos fuera del municipio" :error="form.errors['taxable_base.income_outside_municipality']">
                    <NumberInput id="income_outside" v-model="form.taxable_base.income_outside_municipality" :min="0"></NumberInput>
                </FormField>
                <FormField id="returns" label="Devoluciones, rebajas, descuentos" :error="form.errors['taxable_base.returns_rebates_discounts']">
                    <NumberInput id="returns" v-model="form.taxable_base.returns_rebates_discounts" :min="0"></NumberInput>
                </FormField>
                <FormField id="exports" label="Ingresos por exportaciones" :error="form.errors['taxable_base.export_income']">
                    <NumberInput id="exports" v-model="form.taxable_base.export_income" :min="0"></NumberInput>
                </FormField>
                <FormField id="fixed_asset_sales" label="Venta de activos fijos" :error="form.errors['taxable_base.fixed_asset_sales_income']">
                    <NumberInput id="fixed_asset_sales" v-model="form.taxable_base.fixed_asset_sales_income" :min="0"></NumberInput>
                </FormField>
                <FormField id="excluded" label="Actividades excluidas / no gravadas" :error="form.errors['taxable_base.excluded_income']">
                    <NumberInput id="excluded" v-model="form.taxable_base.excluded_income" :min="0"></NumberInput>
                </FormField>
                <FormField id="exempt" label="Actividades exentas (por acuerdo)" :error="form.errors['taxable_base.exempt_income']">
                    <NumberInput id="exempt" v-model="form.taxable_base.exempt_income" :min="0"></NumberInput>
                </FormField>
            </FormSection>

            <FormSection title="Actividades Gravadas">
                <div class="col-12">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Actividad CIIU</th>
                                <th>Ingreso</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(activity, index) in form.activities" :key="index">
                                <td style="min-width: 16rem;">
                                    <SelectInput v-model="activity.economic_activity_id" :options="activityOptions"></SelectInput>
                                </td>
                                <td style="min-width: 12rem;">
                                    <NumberInput v-model="activity.income" :min="0"></NumberInput>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-danger" @click="removeActivity(index)">Quitar</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-primary" @click="addActivity">Agregar actividad</button>
                    <div v-if="form.errors.activities" class="invalid-feedback d-block">{{ form.errors.activities }}</div>
                </div>
            </FormSection>
        </template>

        <template v-else>
            <FormSection title="Valores Manuales">
                <FormField id="manual_industria" label="Total impuesto de industria y comercio" :error="form.errors['manual_values.industria_value']" required>
                    <NumberInput id="manual_industria" v-model="form.manual_values.industria_value" :min="0"></NumberInput>
                </FormField>
                <FormField id="manual_billboard" label="Impuesto de avisos y tableros" :error="form.errors['manual_values.billboard_value']">
                    <NumberInput id="manual_billboard" v-model="form.manual_values.billboard_value" :min="0"></NumberInput>
                </FormField>
                <FormField id="manual_fire_department" label="Sobretasa bomberil" :error="form.errors['manual_values.fire_department_value']">
                    <NumberInput id="manual_fire_department" v-model="form.manual_values.fire_department_value" :min="0"></NumberInput>
                </FormField>
            </FormSection>
        </template>

        <FormSection title="Recargos" v-if="form.calculation_mode === 'automatic'">
            <FormField id="billboard_enabled" label="Incluir avisos y tableros" :error="form.errors.billboard_enabled">
                <div class="form-check form-switch">
                    <input id="billboard_enabled" v-model="form.billboard_enabled" class="form-check-input" type="checkbox">
                </div>
            </FormField>
            <FormField id="fire_department_enabled" label="Incluir sobretasa bomberil" :error="form.errors.fire_department_enabled">
                <div class="form-check form-switch">
                    <input id="fire_department_enabled" v-model="form.fire_department_enabled" class="form-check-input" type="checkbox">
                </div>
            </FormField>
        </FormSection>

        <FormSection title="Sanciones">
            <div class="col-12">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Sanción</th>
                            <th>Valor</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(sanction, index) in form.sanctions" :key="index">
                            <td style="min-width: 16rem;">
                                <SelectInput v-model="sanction.sanction_id" :options="sanctionOptions"></SelectInput>
                            </td>
                            <td style="min-width: 12rem;">
                                <NumberInput v-model="sanction.value" :min="0"></NumberInput>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-outline-danger" @click="removeSanction(index)">Quitar</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <button type="button" class="btn btn-sm btn-outline-primary" @click="addSanction">Agregar sanción</button>
            </div>
        </FormSection>

        <FormSection title="Descuento e Interés">
            <FormField id="discount_percentage" label="% Descuento pronto pago" :error="form.errors.discount_percentage">
                <NumberInput id="discount_percentage" v-model="form.discount_percentage" :min="0" :max="100" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="interest_percentage" label="% Interés de mora" :error="form.errors.interest_percentage">
                <NumberInput id="interest_percentage" v-model="form.interest_percentage" :min="0" :max="100" :step="0.01"></NumberInput>
            </FormField>

            <div class="col-12">
                <div class="d-flex gap-4">
                    <div class="form-check">
                        <input id="discount_industria" v-model="form.discount_industria" class="form-check-input" type="checkbox">
                        <label class="form-check-label" for="discount_industria">Descuento aplica a industria</label>
                    </div>
                    <div class="form-check">
                        <input id="discount_billboard" v-model="form.discount_billboard" class="form-check-input" type="checkbox">
                        <label class="form-check-label" for="discount_billboard">Descuento aplica a avisos</label>
                    </div>
                    <div class="form-check">
                        <input id="discount_fire_department" v-model="form.discount_fire_department" class="form-check-input" type="checkbox">
                        <label class="form-check-label" for="discount_fire_department">Descuento aplica a bomberil</label>
                    </div>
                </div>
                <div class="d-flex gap-4 mt-2">
                    <div class="form-check">
                        <input id="interest_industria" v-model="form.interest_industria" class="form-check-input" type="checkbox">
                        <label class="form-check-label" for="interest_industria">Interés aplica a industria</label>
                    </div>
                    <div class="form-check">
                        <input id="interest_billboard" v-model="form.interest_billboard" class="form-check-input" type="checkbox">
                        <label class="form-check-label" for="interest_billboard">Interés aplica a avisos</label>
                    </div>
                    <div class="form-check">
                        <input id="interest_fire_department" v-model="form.interest_fire_department" class="form-check-input" type="checkbox">
                        <label class="form-check-label" for="interest_fire_department">Interés aplica a bomberil</label>
                    </div>
                </div>
            </div>
        </FormSection>

        <FormSection title="Otros Valores">
            <FormField id="additional_financial_units" label="Unidades adicionales sector financiero" :error="form.errors.additional_financial_units_value">
                <NumberInput id="additional_financial_units" v-model="form.additional_financial_units_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="security_surcharge" label="Sobretasa de seguridad" :error="form.errors.security_surcharge_value">
                <NumberInput id="security_surcharge" v-model="form.security_surcharge_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="exemption" label="Exención / exoneración" :error="form.errors.exemption_value">
                <NumberInput id="exemption" v-model="form.exemption_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="withholdings" label="Retenciones" :error="form.errors.withholdings_value">
                <NumberInput id="withholdings" v-model="form.withholdings_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="self_withholdings" label="Autorretenciones" :error="form.errors.self_withholdings_value">
                <NumberInput id="self_withholdings" v-model="form.self_withholdings_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="prior_year_advance" label="Anticipo año anterior" :error="form.errors.prior_year_advance_value">
                <NumberInput id="prior_year_advance" v-model="form.prior_year_advance_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="next_year_advance" label="Anticipo año siguiente" :error="form.errors.next_year_advance_value">
                <NumberInput id="next_year_advance" v-model="form.next_year_advance_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="prior_favor_balance" label="Saldo a favor periodo anterior" :error="form.errors.prior_favor_balance_value">
                <NumberInput id="prior_favor_balance" v-model="form.prior_favor_balance_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="voluntary_payment" label="Pago voluntario" :error="form.errors.voluntary_payment_value">
                <NumberInput id="voluntary_payment" v-model="form.voluntary_payment_value" :min="0"></NumberInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
