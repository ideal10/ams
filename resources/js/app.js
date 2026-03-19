import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import { initFlowbite } from 'flowbite';
import LoadScript from 'vue-plugin-load-script';
import Vue3Signature from 'vue3-signature';

router.on('navigate', () => {
    initFlowbite();
});

const numbers = {
    decimal: value => new Intl.NumberFormat('es-CO', { style: 'decimal' }).format(value),
    currency: (value, currency) => `${numbers.decimal(value)}  ${currency}`,
    cop: value => `$${numbers.decimal(value)}`,
};
const month = month => new Date(new Date().getFullYear(), month - 1, 1).toLocaleString('es-CO', { month: 'long' });
const date = val => {
    if (!val) return '';
    const dateStr = typeof val === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(val) ? val.replace(/-/g, '/') : val;
    const d = new Date(dateStr);
    return isNaN(d.getTime()) ? 'Fecha inválida' : d.toLocaleString('es-CO', { day: 'numeric', month: 'long', year: 'numeric' });
};
const timestamp = val => {
    if (!val) return '';
    const dateStr = typeof val === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(val) ? val.replace(/-/g, '/') : val;
    const d = new Date(dateStr);
    return isNaN(d.getTime()) ? 'Fecha inválida' : d.toLocaleString('es-CO', { day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: 'numeric', second: 'numeric' });
};

const openPdf = evt => {
    if (!evt.openPdfFixed) {
        let e = new MouseEvent('click', { ctrlKey: true, altKey: true });
        e.openPdfFixed = true;
        evt.target.dispatchEvent(e);
    }
}

const meses = [
    { value: 1, name: 'Enero' },
    { value: 2, name: 'Febrero' },
    { value: 3, name: 'Marzo' },
    { value: 4, name: 'Abril' },
    { value: 5, name: 'Mayo' },
    { value: 6, name: 'Junio' },
    { value: 7, name: 'Julio' },
    { value: 8, name: 'Agosto' },
    { value: 9, name: 'Septiembre' },
    { value: 10, name: 'Octubre' },
    { value: 11, name: 'Noviembre' },
    { value: 12, name: 'Diciembre' }
];

const AMSPlugin = {
    install: app => {
        app.config.globalProperties.$numbers = numbers;
        app.config.globalProperties.$month = month;
        app.config.globalProperties.$date = date;
        app.config.globalProperties.$timestamp = timestamp;
        app.config.globalProperties.$goBack = () => window.history.back();
        app.config.globalProperties.$goForward = () => window.history.forward();
        app.config.globalProperties.$openPdf = openPdf;
        app.config.globalProperties.$meses = meses;

        app.provide('$numbers', numbers);
        app.provide('$month', month);
        app.provide('$date', date);
        app.provide('$timestamp', timestamp);
        app.provide('$goBack', () => window.history.back());
        app.provide('$goForward', () => window.history.forward());
        app.provide('$openPdf', openPdf);
        app.provide('$meses', meses);
    }
};

createInertiaApp({
    progress: {
        includeCSS: true,
    },
    resolve: name => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
        return pages[`./Pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin)
            .use(AMSPlugin)
            .use(ZiggyVue)
            .use(LoadScript)
            .use(Vue3Signature)
            .mount(el);
    },
})
