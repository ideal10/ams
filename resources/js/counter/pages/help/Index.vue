<script setup lang="ts">
import { ref } from 'vue';
import Layout from '@/counter/layouts/Default.vue';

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
        <section class="help-hero">
            <div class="container">
                <div class="help-hero-body">
                    <span class="help-hero-badge">
                        <i class="bi bi-life-preserver"></i>
                        Centro de ayuda
                    </span>
                    <h1 class="help-hero-title mt-3">Guías paso a paso</h1>
                    <p class="help-hero-lead mt-2">
                        Aprende a consultar y pagar tus trámites municipales en línea. Cada guía te lleva de la mano
                        desde la búsqueda inicial hasta la descarga del comprobante.
                    </p>
                </div>
            </div>
        </section>

        <section class="home-section">
            <div class="container">
                <div class="help-modules mb-4">
                    <button
                        v-for="mod in modules"
                        :key="mod.key"
                        type="button"
                        class="help-module"
                        :class="{
                            'help-module-active': activeModule === mod.key,
                            'help-module-disabled': !mod.available,
                        }"
                        :disabled="!mod.available"
                        @click="mod.available && (activeModule = mod.key as 'property-tax')"
                    >
                        <span class="help-module-icon">
                            <i :class="`bi bi-${mod.icon}`"></i>
                        </span>
                        <span class="help-module-body">
                            <span class="help-module-label">{{ mod.label }}</span>
                            <span v-if="!mod.available" class="help-module-hint">Próximamente</span>
                            <span v-else class="help-module-hint">Guía disponible</span>
                        </span>
                    </button>
                </div>

                <template v-if="activeModule === 'property-tax'">
                    <div class="help-intro-card mb-4">
                        <span class="help-intro-icon"><i class="bi bi-journals"></i></span>
                        <div>
                            <h2 class="home-section-title">Cómo consultar y pagar tu impuesto predial</h2>
                            <p class="lead-pub mt-2 mb-0">
                                Sigue estos cinco pasos para completar el trámite desde el portal. No necesitas registrarte
                                para consultar tu predio ni para realizar el pago.
                            </p>
                        </div>
                    </div>

                    <div class="row g-3 mb-5">
                        <div v-for="step in propertyTaxSteps" :key="step.num" class="col-md-6">
                            <div class="help-step">
                                <div class="help-step-head">
                                    <span class="help-step-num">{{ step.num }}</span>
                                    <span class="help-step-icon">
                                        <i :class="`bi bi-${step.icon}`"></i>
                                    </span>
                                </div>
                                <h3 class="help-step-title">{{ step.title }}</h3>
                                <p class="help-step-desc">{{ step.desc }}</p>
                                <div v-if="step.tip" class="help-step-tip">
                                    <i class="bi bi-lightbulb-fill"></i>
                                    <span>{{ step.tip }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="help-subsection mb-5">
                        <div class="mb-3">
                            <span class="help-subsection-kicker">
                                <i class="bi bi-plus-circle-fill"></i>
                                También en el módulo
                            </span>
                            <h2 class="home-section-title mt-3">Notificaciones jurídicas</h2>
                            <p class="lead-pub mt-2" style="max-width: 44rem;">
                                Actos administrativos que la entidad publica para notificar la liquidación oficial del impuesto
                                predial cuando existen vigencias vencidas. Reemplazan la notificación personal cuando no ha sido
                                posible ubicar al contribuyente por los medios ordinarios.
                            </p>
                        </div>

                        <div class="row g-3">
                            <div v-for="step in legalNotificationsSteps" :key="step.num" class="col-md-4">
                                <div class="help-substep">
                                    <div class="help-substep-head">
                                        <span class="help-substep-num">{{ step.num }}</span>
                                        <span class="help-substep-icon">
                                            <i :class="`bi bi-${step.icon}`"></i>
                                        </span>
                                    </div>
                                    <h3 class="help-substep-title">{{ step.title }}</h3>
                                    <p class="help-substep-desc">{{ step.desc }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="help-faq-section">
                        <div class="mb-3">
                            <div class="kicker">Preguntas frecuentes</div>
                            <h2 class="home-section-title mt-2">Dudas comunes sobre el pago del predial</h2>
                        </div>

                        <div class="help-faq-list">
                            <div
                                v-for="(faq, index) in faqs"
                                :key="faq.question"
                                class="help-faq"
                                :class="{ 'help-faq-open': openFaq === index }"
                            >
                                <button
                                    type="button"
                                    class="help-faq-toggle"
                                    :aria-expanded="openFaq === index"
                                    @click="toggleFaq(index)"
                                >
                                    <span>{{ faq.question }}</span>
                                    <i class="bi bi-chevron-down help-faq-chevron"></i>
                                </button>
                                <div v-show="openFaq === index" class="help-faq-answer">
                                    {{ faq.answer }}
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </section>
    </Layout>
</template>
