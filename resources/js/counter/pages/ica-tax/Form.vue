<script setup lang="ts">
import { computed } from 'vue';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
import BackLink from '@/counter/components/BackLink.vue';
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
            <div class="mb-3"><BackLink :href="showTaxpayer(taxpayer.id).url">{{ taxpayer.name }}</BackLink></div>
            <span class="kicker">{{ taxpayer.identification_number }}</span>
            <h1 class="heading-section mb-4">{{ declaration ? 'Editar borrador' : 'Nueva declaración' }}</h1>

            <form novalidate @submit.prevent="submit">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <AppCard title="Datos de la declaración" icon="calendar3">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small" for="form_type">Formulario</label>
                                    <select id="form_type" v-model="form.form_type" class="form-select" :disabled="!!declaration">
                                        <option v-for="type in formTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small" for="fiscal_year">Año gravable</label>
                                    <input id="fiscal_year" v-model.number="form.fiscal_year" type="number" :max="maxYear" min="2000" class="form-control" :class="{ 'is-invalid': errors.fiscal_year }" :disabled="!!declaration">
                                    <div v-if="errors.fiscal_year" class="invalid-feedback">{{ errors.fiscal_year }}</div>
                                </div>
                                <div v-if="isWithholding" class="col-md-4">
                                    <label class="form-label small" for="period">Mes</label>
                                    <input id="period" v-model.number="form.period" type="number" min="1" max="12" class="form-control" :class="{ 'is-invalid': errors.period }">
                                    <div v-if="errors.period" class="invalid-feedback">{{ errors.period }}</div>
                                </div>
                                <div v-else class="col-md-4">
                                    <label class="form-label small" for="activity_type">Actividad principal</label>
                                    <select id="activity_type" v-model="form.activity_type" class="form-select">
                                        <option v-for="type in activityTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                    </select>
                                </div>
                            </div>
                        </AppCard>

                        <AppCard v-if="!isWithholding" title="Ingresos por actividad" icon="shop" class="mt-4">
                            <div v-for="(row, position) in form.activities" :key="position" class="row g-2 mb-2">
                                <div class="col-md-8">
                                    <select v-model="row.economic_activity_id" class="form-select" :aria-label="`Actividad ${position + 1}`">
                                        <option v-for="activity in activities" :key="activity.id" :value="activity.id">{{ activity.code }} — {{ activity.name }}</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <input v-model="row.income" type="number" min="0" class="form-control" placeholder="Ingresos gravables" :class="{ 'is-invalid': errors[`activities.${position}.income`] }">
                                </div>
                                <div class="col-md-1">
                                    <button type="button" class="btn btn-outline-secondary w-100" aria-label="Quitar" @click="form.activities.splice(position, 1)"><i class="bi bi-x"></i></button>
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="addActivity">Agregar actividad</button>
                        </AppCard>

                        <AppCard v-if="!isWithholding" title="Renglones del formulario" icon="list-ol" class="mt-4">
                            <div class="row g-2">
                                <div v-for="line in lines" :key="line.line" class="col-md-6">
                                    <label class="form-label small" :for="`line-${line.line}`">{{ line.line }}. {{ line.label }}</label>
                                    <input :id="`line-${line.line}`" v-model="form.amounts[line.line]" type="number" min="0" class="form-control" :class="{ 'is-invalid': errors[`amounts.${line.line}`] }">
                                </div>
                            </div>
                            <p class="small text-muted-pub mt-2 mb-0">Las retenciones, autorretenciones y anticipos que AMS ya conoce se llenan solos si deja el renglón en blanco.</p>
                        </AppCard>

                        <AppCard v-if="isWithholding" title="Retenciones practicadas" icon="people" class="mt-4">
                            <div v-for="(row, position) in form.withholdings" :key="position" class="row g-2 mb-2">
                                <div class="col-md-3"><input v-model="row.identification" class="form-control" placeholder="Identificación"></div>
                                <div class="col-md-5"><input v-model="row.name" class="form-control" placeholder="Nombre del retenido"></div>
                                <div class="col-md-3"><input v-model="row.amount" type="number" min="0" class="form-control" placeholder="Valor retenido"></div>
                                <div class="col-md-1">
                                    <button type="button" class="btn btn-outline-secondary w-100" aria-label="Quitar" @click="form.withholdings.splice(position, 1)"><i class="bi bi-x"></i></button>
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="addWithholding">Agregar retenido</button>
                        </AppCard>
                    </div>

                    <div class="col-lg-4">
                        <AppCard title="Liquidación" icon="calculator">
                            <div v-if="previewError" class="small text-muted-pub">{{ previewError }}</div>
                            <template v-if="totals">
                                <div v-for="line in totals.lines.filter((line) => Number(line.amount) !== 0)" :key="line.line" class="d-flex justify-content-between small py-1">
                                    <span>{{ line.line }}. {{ line.label }}</span>
                                    <span>{{ formatCurrency(Number(line.amount)) }}</span>
                                </div>
                                <div class="d-flex justify-content-between fw-bold border-top pt-2 mt-2">
                                    <span>Total a pagar</span>
                                    <span>{{ formatCurrency(Number(totals.total)) }}</span>
                                </div>
                            </template>
                            <div v-if="Object.keys(form.errors).length" class="alert alert-danger small mt-3 mb-0">Revise los datos marcados.</div>
                            <button type="submit" class="btn btn-emerald w-100 mt-3" :disabled="form.processing">Guardar borrador</button>
                            <p class="small text-muted-pub mt-2 mb-0">Después de guardar podrá revisarla y firmarla para presentarla.</p>
                        </AppCard>
                    </div>
                </div>
            </form>
        </PageContainer>
    </Layout>
</template>
