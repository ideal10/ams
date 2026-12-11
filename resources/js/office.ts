import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import { ActionsPlugin } from '@/shared/actions_plugin';
import { PrintPlugin } from '@/shared/format_plugin';
import { installEmbedBridge, isEmbedded } from '@/shared/embed/bridge';
import 'bootstrap';
import type { DefineComponent } from 'vue';

installEmbedBridge();

createInertiaApp({
    id: 'office-app',
    resolve: name => {
        const pages = import.meta.glob<DefineComponent>('./office/pages/**/*.vue', { eager: true });
        return pages[`./office/pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(ActionsPlugin)
            .use(PrintPlugin)
            .mount(el);
    },
    // Embedded, financiero draws the progress on its loading title (see the embed bridge).
    progress: isEmbedded ? false : { showSpinner: true },
});
