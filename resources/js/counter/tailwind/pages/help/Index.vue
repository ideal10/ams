<script setup lang="ts">
import { ref } from 'vue';
import Layout from '@/counter/tailwind/layouts/Default.vue';

const title = 'Ayuda';

const modules = [
    { key: 'property-tax', label: 'Impuesto Predial', icon: 'journals', available: true },
    { key: 'ica', label: 'Industria y Comercio', icon: 'shop', available: false },
    { key: 'vehicular', label: 'Impuesto Vehicular', icon: 'car-front', available: false },
];

const activeModule = ref<'property-tax'>('property-tax');

const propertyTaxSteps = [
    {
        num: '01',
        icon: 'search',
        title: 'Busca tu predio',
        desc: 'Abre el módulo de Impuesto Predial desde el menú y escribe la matrícula inmobiliaria, la cédula catastral o la dirección del predio en el buscador. El sistema listará los predios que coincidan.',
        tip: 'La matrícula inmobiliaria aparece en tu certificado de tradición y libertad y la cédula catastral en el recibo del predial de años anteriores. Si no tienes ninguno a mano, la dirección del predio también funciona.',
    },
    {
        num: '02',
        icon: 'clipboard-data',
        title: 'Revisa el detalle',
        desc: 'Haz doble clic sobre el predio para ver la información vigente: dirección, avalúo, tipo, destino, propietarios y los periodos por liquidar.',
        tip: null,
    },
    {
        num: '03',
        icon: 'file-earmark-arrow-down',
        title: 'Descarga el estado de cuenta',
        desc: 'En la pestaña de periodos pendientes puedes descargar el estado de cuenta en PDF con el detalle de todas las vigencias por pagar y sus intereses.',
        tip: null,
    },
    {
        num: '04',
        icon: 'credit-card-2-front',
        title: 'Realiza el pago en línea',
        desc: 'Selecciona las vigencias que deseas pagar y presiona el botón de pago. Serás redirigido a ecollect, donde eliges el medio de pago y completas la transacción.',
        tip: 'Los pagos se procesan a través de ecollect, la pasarela de recaudo autorizada. Nunca se te pedirán tus claves bancarias dentro del portal.',
    },
    {
        num: '05',
        icon: 'file-earmark-check',
        title: 'Descarga el comprobante',
        desc: 'Al finalizar la transacción, ecollect te devuelve al portal con el resultado. Si el pago es exitoso puedes descargar el comprobante inmediatamente y consultarlo después desde el detalle del predio.',
        tip: null,
    },
];

const legalNotificationsSteps = [
    {
        num: '1',
        icon: 'box-arrow-in-right',
        title: 'Ingresa al módulo',
        desc: 'Abre "Notificaciones jurídicas" desde el submenú de Impuesto Predial en la barra de navegación, o desde el enlace directo en la tarjeta de Predial del inicio.',
    },
    {
        num: '2',
        icon: 'funnel',
        title: 'Ubica la notificación',
        desc: 'Usa el buscador para filtrar por el número consecutivo del acto, la cédula catastral del predio o los datos del titular.',
    },
    {
        num: '3',
        icon: 'file-earmark-arrow-down',
        title: 'Descarga el documento',
        desc: 'Descarga cada notificación en PDF de forma individual. Si necesitas varias, indica un rango de consecutivos para obtener todo el lote en un único archivo.',
    },
];

const faqs = [
    {
        question: '¿Necesito registrarme para consultar mi predio?',
        answer: 'No. La consulta del estado del predio es pública siempre que conozcas la matrícula inmobiliaria, la cédula catastral o la dirección. El registro sirve para enlazar tus predios a una cuenta y llevar el historial de tus consultas y pagos.',
    },
    {
        question: '¿Cómo enlazo un predio a mi cuenta?',
        answer: 'El enlace se hace de forma presencial. Después de crear tu cuenta en el portal, acércate a la ventanilla de Tesorería de la alcaldía con tu documento de identidad y los datos del predio. Allí verificarán la titularidad y enlazarán el predio a tu cuenta para que puedas hacerle seguimiento desde tu perfil.',
    },
    {
        question: '¿Qué medios de pago están habilitados?',
        answer: 'Los pagos se realizan a través de ecollect, la pasarela de recaudo autorizada por la entidad. Desde ahí puedes elegir el medio disponible (débito de cuenta bancaria y demás opciones habilitadas por la pasarela).',
    },
    {
        question: '¿Puedo pagar solo algunas vigencias?',
        answer: 'Sí. Al momento del pago puedes seleccionar las vigencias que quieras cubrir. Ten presente que dejar vigencias pendientes puede generar intereses adicionales en la siguiente liquidación.',
    },
    {
        question: 'Si el pago falla, ¿mi predio queda marcado como pagado?',
        answer: 'No. El pago solo se registra cuando ecollect confirma que la transacción fue exitosa. Si falla, no se descuenta ningún valor y puedes intentar de nuevo.',
    },
    {
        question: '¿En cuánto tiempo se refleja el pago?',
        answer: 'El pago queda registrado en el portal en el momento en que ecollect confirma la transacción. Al volver al portal ya verás el predio actualizado.',
    },
];

const openFaq = ref<number | null>(null);
const toggleFaq = (index: number) => {
    openFaq.value = openFaq.value === index ? null : index;
};
</script>

<template>
    <Layout :title>
        <section class="tw:border-b tw:border-emerald-100 tw:bg-linear-to-b tw:from-emerald-50 tw:to-white">
            <div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:py-12 tw:sm:px-6 tw:lg:px-8">
                <span class="tw:inline-flex tw:items-center tw:gap-2 tw:rounded-full tw:border tw:border-emerald-200 tw:bg-white tw:px-3 tw:py-1 tw:text-xs tw:font-semibold tw:text-emerald-800">
                    <i class="bi bi-life-preserver"></i>
                    Centro de ayuda
                </span>
                <h1 class="tw:mt-4 tw:text-3xl tw:font-extrabold tw:tracking-tight tw:text-slate-900">Guías paso a paso</h1>
                <p class="tw:mt-2 tw:max-w-2xl tw:text-slate-600">
                    Aprende a consultar y pagar tus trámites municipales en línea. Cada guía te lleva de la mano
                    desde la búsqueda inicial hasta la descarga del comprobante.
                </p>
            </div>
        </section>

        <section class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:py-10 tw:sm:px-6 tw:lg:px-8">
            <div class="tw:mb-6 tw:grid tw:grid-cols-1 tw:gap-3 tw:sm:grid-cols-3">
                <button
                    v-for="mod in modules"
                    :key="mod.key"
                    type="button"
                    class="tw:flex tw:items-center tw:gap-3 tw:rounded-xl tw:border tw:p-4 tw:text-left tw:transition"
                    :class="activeModule === mod.key
                        ? 'tw:border-emerald-500 tw:bg-emerald-50 tw:ring-2 tw:ring-emerald-500/20'
                        : mod.available
                            ? 'tw:border-slate-200 tw:bg-white tw:hover:border-slate-300'
                            : 'tw:cursor-not-allowed tw:border-slate-200 tw:bg-slate-50 tw:opacity-70'"
                    :disabled="!mod.available"
                    @click="mod.available && (activeModule = mod.key as 'property-tax')"
                >
                    <span
                        class="tw:inline-flex tw:size-10 tw:shrink-0 tw:items-center tw:justify-center tw:rounded-lg"
                        :class="mod.available ? 'tw:bg-emerald-100 tw:text-emerald-700' : 'tw:bg-slate-100 tw:text-slate-500'"
                    >
                        <i :class="`bi bi-${mod.icon}`"></i>
                    </span>
                    <span class="tw:flex tw:flex-col">
                        <span class="tw:font-semibold tw:text-slate-900">{{ mod.label }}</span>
                        <span class="tw:text-xs tw:text-slate-500">{{ mod.available ? 'Guía disponible' : 'Próximamente' }}</span>
                    </span>
                </button>
            </div>

            <template v-if="activeModule === 'property-tax'">
                <div class="ct-card tw:mb-6 tw:flex tw:items-start tw:gap-4">
                    <span class="tw:inline-flex tw:size-11 tw:shrink-0 tw:items-center tw:justify-center tw:rounded-xl tw:bg-emerald-600 tw:text-lg tw:text-white">
                        <i class="bi bi-journals"></i>
                    </span>
                    <div>
                        <h2 class="tw:text-xl tw:font-bold tw:text-slate-900">Cómo consultar y pagar tu impuesto predial</h2>
                        <p class="ct-lead tw:mt-2">
                            Sigue estos cinco pasos para completar el trámite desde el portal. No necesitas registrarte
                            para consultar tu predio ni para realizar el pago.
                        </p>
                    </div>
                </div>

                <div class="tw:mb-10 tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-2">
                    <div v-for="step in propertyTaxSteps" :key="step.num" class="ct-card tw:flex tw:flex-col">
                        <div class="tw:mb-3 tw:flex tw:items-center tw:justify-between">
                            <span class="tw:text-3xl tw:font-extrabold tw:text-emerald-200">{{ step.num }}</span>
                            <span class="tw:inline-flex tw:size-10 tw:items-center tw:justify-center tw:rounded-lg tw:bg-emerald-50 tw:text-emerald-700">
                                <i :class="`bi bi-${step.icon}`"></i>
                            </span>
                        </div>
                        <h3 class="ct-heading-card tw:mb-1">{{ step.title }}</h3>
                        <p class="tw:text-sm tw:leading-relaxed tw:text-slate-600">{{ step.desc }}</p>
                        <div v-if="step.tip" class="tw:mt-3 tw:flex tw:gap-2 tw:rounded-lg tw:bg-amber-50 tw:p-3 tw:text-sm tw:text-amber-900">
                            <i class="bi bi-lightbulb-fill tw:text-amber-500"></i>
                            <span>{{ step.tip }}</span>
                        </div>
                    </div>
                </div>

                <div class="tw:mb-10">
                    <div class="tw:mb-4">
                        <span class="tw:inline-flex tw:items-center tw:gap-2 tw:text-xs tw:font-semibold tw:tracking-wide tw:text-emerald-700 tw:uppercase">
                            <i class="bi bi-plus-circle-fill"></i>
                            También en el módulo
                        </span>
                        <h2 class="tw:mt-3 tw:text-xl tw:font-bold tw:text-slate-900">Notificaciones jurídicas</h2>
                        <p class="ct-lead tw:mt-2 tw:max-w-176">
                            Actos administrativos que la entidad publica para notificar la liquidación oficial del impuesto
                            predial cuando existen vigencias vencidas. Reemplazan la notificación personal cuando no ha sido
                            posible ubicar al contribuyente por los medios ordinarios.
                        </p>
                    </div>

                    <div class="tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-3">
                        <div v-for="step in legalNotificationsSteps" :key="step.num" class="tw:rounded-xl tw:border tw:border-slate-200 tw:bg-slate-50 tw:p-5">
                            <div class="tw:mb-3 tw:flex tw:items-center tw:gap-3">
                                <span class="tw:inline-flex tw:size-7 tw:items-center tw:justify-center tw:rounded-full tw:bg-emerald-600 tw:text-xs tw:font-bold tw:text-white">{{ step.num }}</span>
                                <span class="tw:text-emerald-700">
                                    <i :class="`bi bi-${step.icon}`"></i>
                                </span>
                            </div>
                            <h3 class="ct-heading-card tw:mb-1">{{ step.title }}</h3>
                            <p class="tw:text-sm tw:leading-relaxed tw:text-slate-600">{{ step.desc }}</p>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="tw:mb-4">
                        <div class="ct-kicker">Preguntas frecuentes</div>
                        <h2 class="tw:mt-2 tw:text-xl tw:font-bold tw:text-slate-900">Dudas comunes sobre el pago del predial</h2>
                    </div>

                    <div class="tw:divide-y tw:divide-slate-200 tw:overflow-hidden tw:rounded-xl tw:border tw:border-slate-200 tw:bg-white">
                        <div v-for="(faq, index) in faqs" :key="faq.question">
                            <button
                                type="button"
                                class="tw:flex tw:w-full tw:items-center tw:justify-between tw:gap-4 tw:px-5 tw:py-4 tw:text-left tw:font-medium tw:text-slate-900 tw:hover:bg-slate-50"
                                :aria-expanded="openFaq === index"
                                @click="toggleFaq(index)"
                            >
                                <span>{{ faq.question }}</span>
                                <i class="bi bi-chevron-down tw:text-slate-400 tw:transition-transform" :class="{ 'tw:rotate-180': openFaq === index }"></i>
                            </button>
                            <div v-show="openFaq === index" class="tw:px-5 tw:pb-4 tw:text-sm tw:leading-relaxed tw:text-slate-600">
                                {{ faq.answer }}
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </section>
    </Layout>
</template>
