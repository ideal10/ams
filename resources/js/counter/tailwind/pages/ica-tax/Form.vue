<script setup lang="ts">
import { computed } from 'vue';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import AppCard from '@/counter/tailwind/components/AppCard.vue';
import BackLink from '@/counter/tailwind/components/BackLink.vue';
import { show as showTaxpayer } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalController';
import { useIcaDeclarationForm } from '@/counter/composables/useIcaDeclarationForm';
import { formatCurrency } from '@/counter/formatting';
import type { IcaPortalFormProps } from '@/counter/types/IcaTax';

const props = defineProps<IcaPortalFormProps>();

const { form, isWithholding, totals, previewError, addActivity, addWithholding, submit } = useIcaDeclarationForm(props);
const errors = computed(() => form.errors as Record<string, string | undefined>);
</script>

<template>
    <Layout title="Declaración de industria y comercio">
        <PageContainer>
            <div class="tw:mb-3"><BackLink :href="showTaxpayer(taxpayer.id).url">{{ taxpayer.name }}</BackLink></div>
            <span class="ct-kicker">{{ taxpayer.identification_number }}</span>
            <h1 class="ct-heading tw:mb-6">{{ declaration ? 'Editar borrador' : 'Nueva declaración' }}</h1>

            <form novalidate @submit.prevent="submit">
                <div class="tw:grid tw:gap-6 tw:lg:grid-cols-12">
                    <div class="tw:lg:col-span-8">
                        <AppCard title="Datos de la declaración" icon="calendar3">
                            <div class="tw:grid tw:gap-3 tw:md:grid-cols-12">
                                <div class="tw:md:col-span-4">
                                    <label class="ct-label" for="form_type">Formulario</label>
                                    <select id="form_type" v-model="form.form_type" class="ct-input" :disabled="!!declaration">
                                        <option v-for="type in formTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                    </select>
                                </div>
                                <div class="tw:md:col-span-4">
                                    <label class="ct-label" for="fiscal_year">Año gravable</label>
                                    <input id="fiscal_year" v-model.number="form.fiscal_year" type="number" :max="maxYear" min="2000" class="ct-input" :class="{ 'ct-input-invalid': errors.fiscal_year }" :disabled="!!declaration">
                                    <div v-if="errors.fiscal_year" class="ct-field-error">{{ errors.fiscal_year }}</div>
                                </div>
                                <div v-if="isWithholding" class="tw:md:col-span-4">
                                    <label class="ct-label" for="period">Mes</label>
                                    <input id="period" v-model.number="form.period" type="number" min="1" max="12" class="ct-input" :class="{ 'ct-input-invalid': errors.period }">
                                    <div v-if="errors.period" class="ct-field-error">{{ errors.period }}</div>
                                </div>
                                <div v-else class="tw:md:col-span-4">
                                    <label class="ct-label" for="activity_type">Actividad principal</label>
                                    <select id="activity_type" v-model="form.activity_type" class="ct-input">
                                        <option v-for="type in activityTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                    </select>
                                </div>
                            </div>
                        </AppCard>

                        <AppCard v-if="!isWithholding" title="Ingresos por actividad" icon="shop" class="tw:mt-6">
                            <div v-for="(row, position) in form.activities" :key="position" class="tw:mb-2 tw:grid tw:gap-2 tw:md:grid-cols-12">
                                <div class="tw:md:col-span-8">
                                    <select v-model="row.economic_activity_id" class="ct-input" :aria-label="`Actividad ${position + 1}`">
                                        <option v-for="activity in activities" :key="activity.id" :value="activity.id">{{ activity.code }} — {{ activity.name }}</option>
                                    </select>
                                </div>
                                <div class="tw:md:col-span-3">
                                    <input v-model="row.income" type="number" min="0" class="ct-input" placeholder="Ingresos gravables" :class="{ 'ct-input-invalid': errors[`activities.${position}.income`] }">
                                </div>
                                <div class="tw:md:col-span-1">
                                    <button type="button" class="ct-btn ct-btn-outline tw:w-full" aria-label="Quitar" @click="form.activities.splice(position, 1)"><i class="bi bi-x"></i></button>
                                </div>
                            </div>
                            <button type="button" class="ct-btn ct-btn-outline ct-btn-sm" @click="addActivity">Agregar actividad</button>
                        </AppCard>

                        <AppCard v-if="!isWithholding" title="Renglones del formulario" icon="list-ol" class="tw:mt-6">
                            <div class="tw:grid tw:gap-2 tw:md:grid-cols-12">
                                <div v-for="line in lines" :key="line.line" class="tw:md:col-span-6">
                                    <label class="ct-label" :for="`line-${line.line}`">{{ line.line }}. {{ line.label }}</label>
                                    <input :id="`line-${line.line}`" v-model="form.amounts[line.line]" type="number" min="0" class="ct-input" :class="{ 'ct-input-invalid': errors[`amounts.${line.line}`] }">
                                </div>
                            </div>
                            <p class="tw:mt-2 tw:text-sm tw:text-slate-500">Las retenciones, autorretenciones y anticipos que AMS ya conoce se llenan solos si deja el renglón en blanco.</p>
                        </AppCard>

                        <AppCard v-if="isWithholding" title="Retenciones practicadas" icon="people" class="tw:mt-6">
                            <div v-for="(row, position) in form.withholdings" :key="position" class="tw:mb-2 tw:grid tw:gap-2 tw:md:grid-cols-12">
                                <div class="tw:md:col-span-3"><input v-model="row.identification" class="ct-input" placeholder="Identificación"></div>
                                <div class="tw:md:col-span-5"><input v-model="row.name" class="ct-input" placeholder="Nombre del retenido"></div>
                                <div class="tw:md:col-span-3"><input v-model="row.amount" type="number" min="0" class="ct-input" placeholder="Valor retenido"></div>
                                <div class="tw:md:col-span-1">
                                    <button type="button" class="ct-btn ct-btn-outline tw:w-full" aria-label="Quitar" @click="form.withholdings.splice(position, 1)"><i class="bi bi-x"></i></button>
                                </div>
                            </div>
                            <button type="button" class="ct-btn ct-btn-outline ct-btn-sm" @click="addWithholding">Agregar retenido</button>
                        </AppCard>
                    </div>

                    <div class="tw:lg:col-span-4">
                        <AppCard title="Liquidación" icon="calculator">
                            <div v-if="previewError" class="tw:text-sm tw:text-slate-500">{{ previewError }}</div>
                            <template v-if="totals">
                                <div v-for="line in totals.lines.filter((line) => Number(line.amount) !== 0)" :key="line.line" class="tw:flex tw:justify-between tw:py-1 tw:text-sm">
                                    <span>{{ line.line }}. {{ line.label }}</span>
                                    <span>{{ formatCurrency(Number(line.amount)) }}</span>
                                </div>
                                <div class="tw:mt-2 tw:flex tw:justify-between tw:border-t tw:border-slate-200 tw:pt-2 tw:font-bold">
                                    <span>Total a pagar</span>
                                    <span>{{ formatCurrency(Number(totals.total)) }}</span>
                                </div>
                            </template>
                            <div v-if="Object.keys(form.errors).length" class="tw:mt-3 tw:rounded-lg tw:bg-red-50 tw:p-3 tw:text-sm tw:text-red-700">Revise los datos marcados.</div>
                            <button type="submit" class="ct-btn ct-btn-primary tw:w-full tw:mt-3" :disabled="form.processing">Guardar borrador</button>
                            <p class="tw:mt-2 tw:text-sm tw:text-slate-500">Después de guardar podrá revisarla y firmarla para presentarla.</p>
                        </AppCard>
                    </div>
                </div>
            </form>
        </PageContainer>
    </Layout>
</template>
