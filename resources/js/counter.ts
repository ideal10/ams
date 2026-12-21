import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ActionsPlugin } from '@/shared/actions_plugin';
import { PrintPlugin } from '@/shared/format_plugin';
import { startEcho } from '@/counter/echo';
import 'bootstrap';
import type { DefineComponent } from 'vue';

startEcho();

createInertiaApp({
    id: 'counter-app',
    resolve: name => {
        const pages = import.meta.glob<DefineComponent>('./counter/pages/**/*.vue', { eager: true });
        return pages[`./counter/pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ActionsPlugin)
            .use(PrintPlugin)
            .mount(el);
    },
    progress: { showSpinner: true },
});
