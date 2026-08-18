import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import { ActionsPlugin } from '@/shared/actions_plugin';
import { PrintPlugin } from '@/shared/format_plugin';
import { installEmbeddedQueryPersistence } from '@/private/router/persistEmbeddedQuery';
import 'bootstrap';
import type { DefineComponent } from 'vue';

installEmbeddedQueryPersistence();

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
            .use(ActionsPlugin)
            .use(PrintPlugin)
            .mount(el);
    },
    progress: { showSpinner: true },
});
