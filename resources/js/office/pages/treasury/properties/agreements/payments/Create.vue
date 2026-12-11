<script setup lang="ts">
import { computed, reactive } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import MoneyInput from '@/office/components/forms/inputs/MoneyInput.vue';
import DateInput from '@/office/components/forms/inputs/DateInput.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementPaymentController';
import { formatDate } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAgreement } from '@/office/types/treasury/PropertyTaxAgreement';
import type { PropertyTaxAgreementInstallment } from '@/office/types/treasury/PropertyTaxAgreementInstallment';
import agreementPaymentsRoutes from '@/routes/office/treasury/properties/agreements/payments';
import propertyAgreementsRoutes from '@/routes/office/treasury/properties/agreements';

type BankAccount = { account: string; number: string | null; bank_name: string | null; type: string | null };

const { property, agreement, installments, bankAccounts, defaultBankAccount } = defineProps<{
    property: Property;
    agreement: PropertyTaxAgreement;
    installments: Array<PropertyTaxAgreementInstallment>;
    bankAccounts: Array<BankAccount>;
    defaultBankAccount: string | null;
}>();

const bankAccountOptions = computed(() => {
    const options = bankAccounts.map((a) => ({
        value: a.account,
        label: [a.bank_name, a.number].filter(Boolean).join(' — ') || a.account,
    }));

    // Financiero's list may be unavailable; the tenant's default account still lets the payment through.
    if (defaultBankAccount && !options.some((o) => o.value === defaultBankAccount)) {
        options.unshift({ value: defaultBankAccount, label: defaultBankAccount });
    }

    return options;
});

const page = usePage<{ errors: Record<string, string> }>();

const selected = reactive<Record<string, { checked: boolean; amount: number | null }>>(
    Object.fromEntries(installments.map((i) => [i.id as string, { checked: false, amount: i.amount }])),
);

const form = useForm({
    installments: [] as Array<{ id: string; amount: number | null }>,
    payment_method: 'bank' as 'bank' | 'cash',
    bank_account: defaultBankAccount as string | null,
    paid_on: new Date().toLocaleDateString('en-CA') as string | null,
    concept: null as string | null,
});

const total = computed(() => {
    return Object.values(selected)
        .filter((s) => s.checked)
        .reduce((sum, s) => sum + (s.amount ?? 0), 0);
});

function submit() {
    form.installments = installments
        .filter((i) => selected[i.id as string].checked)
        .map((i) => ({ id: i.id as string, amount: selected[i.id as string].amount }));

    form.post(store({ property, agreement }).url);
}
</script>

<template>
    <FormPage create-route="office.treasury.properties.agreements.payments.create" :create-href="agreementPaymentsRoutes.create({ property: property.id!, agreement: agreement.id! }).url" :back-href="propertyAgreementsRoutes.show({ property: property.id!, agreement: agreement.id! }).url" :layout="PropertyTax" title="Registrar Abono" :form="form" @submit="submit">
        <ErrorAlert v-if="page.props.errors?.error" :message="page.props.errors.error"></ErrorAlert>

        <FormSection title="Cuotas pendientes">
            <div v-for="installment in installments" :key="installment.id" class="col-12">
                <div class="row g-2 align-items-center">
                    <div class="col-auto">
                        <input
                            :id="`checked_${installment.id}`"
                            v-model="selected[installment.id as string].checked"
                            type="checkbox"
                            class="form-check-input"
                        >
                    </div>
                    <div class="col-md-3">
                        <label :for="`checked_${installment.id}`">
                            Cuota {{ installment.number }} — vence {{ formatDate(installment.due_date) }}
                        </label>
                    </div>
                    <div class="col-md-4">
                        <MoneyInput
                            :id="`amount_${installment.id}`"
                            v-model="selected[installment.id as string].amount"
                            :disabled="!selected[installment.id as string].checked"
                            :error="(form.errors as Record<string, string>)[`installments.${installments.indexOf(installment)}.amount`]"
                        ></MoneyInput>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="alert alert-info">
                    Total a abonar: {{ formatCurrency(total) }}
                </div>
            </div>
        </FormSection>

        <FormSection title="Recaudo">
            <div class="col-md-4">
                <label class="field-label" for="payment_method">Medio de pago</label>
                <SelectInput
                    id="payment_method"
                    v-model="form.payment_method"
                    :options="[{ value: 'bank', label: 'Banco' }, { value: 'cash', label: 'Efectivo (caja)' }]"
                    :error="form.errors.payment_method"
                ></SelectInput>
            </div>
            <div v-if="form.payment_method === 'bank'" class="col-md-4">
                <label class="field-label" for="bank_account">Cuenta bancaria</label>
                <SelectInput
                    id="bank_account"
                    v-model="form.bank_account"
                    :options="bankAccountOptions"
                    :error="form.errors.bank_account"
                ></SelectInput>
            </div>
            <div class="col-md-4">
                <label class="field-label" for="paid_on">Fecha del pago</label>
                <DateInput id="paid_on" v-model="form.paid_on" :error="form.errors.paid_on"></DateInput>
            </div>
            <div class="col-12">
                <label class="field-label" for="concept">Concepto (opcional)</label>
                <TextInput
                    id="concept"
                    v-model="form.concept"
                    placeholder="Por defecto: Abono Nro. N del acuerdo de pago predial Nro. X"
                    :error="form.errors.concept"
                ></TextInput>
            </div>
        </FormSection>
    </FormPage>
</template>
