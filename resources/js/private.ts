import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import { createI18n } from 'vue-i18n';
import { ActionsPlugin } from '@/shared/actions_plugin';
import { PrintPlugin } from '@/shared/format_plugin';
import 'bootstrap';
import es from '@/private/lang/es.json';
import type { DefineComponent } from 'vue';

const i18n = createI18n({
    legacy: false,
    locale: 'es',
    messages: { es },
});

createInertiaApp({
    id: 'private-app',
    resolve: name => {
        const pages = import.meta.glob<DefineComponent>('./private/pages/**/*.vue', { eager: true });
        return pages[`./private/pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18n)
            .use(ActionsPlugin)
            .use(PrintPlugin)
            .mount(el);
    },
    progress: { showSpinner: true },
});
