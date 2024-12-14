import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import { initFlowbite } from 'flowbite';
import LoadScript from 'vue-plugin-load-script';
import Vue3Signature from 'vue3-signature';

router.on('navigate', () => {
    initFlowbite();
})

const numbers = {
    decimal: value => new Intl.NumberFormat('es-CO', { style: 'decimal' }).format(value),
    currency: (value, currency) => `${numbers.decimal(value)}  ${currency}`,
    cop: value => `$${numbers.decimal(value)}`,
};
const month = month => new Date(new Date().getFullYear(), month - 1, 1).toLocaleString('es-CO', { month: 'long' });
const date = date => new Date(date).toLocaleString('es-CO', { month: 'long', day: 'numeric', year: 'numeric' });

createInertiaApp({
    progress: {
        includeCSS: true
    },
    resolve: name => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
        return pages[`./Pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        let app = createApp({ render: () => h(App, props) });

        app.config.globalProperties.$numbers = numbers;
        app.config.globalProperties.$month = month;
        app.config.globalProperties.$date = date;
        app.config.globalProperties.$goBack = () => window.history.back();
        app.config.globalProperties.$goForward = () => window.history.forward();

        app.use(plugin)
            .use(ZiggyVue)
            .use(LoadScript)
            .use(Vue3Signature)
            .mount(el);
    },
})
