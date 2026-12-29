import { createApp, h } from 'vue';
import { createInertiaApp, Link } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import { configure } from '@ideal10/stylebook';
import { ActionsPlugin } from '@/shared/actions_plugin';
import { PrintPlugin } from '@/shared/format_plugin';
import { installEmbedBridge, isEmbedded } from '@/shared/embed/bridge';
import type { DefineComponent } from 'vue';

installEmbedBridge();

// The stylebook draws every link with Inertia's, so they move without a reload.
// Toasts, confirm() and alert() mount themselves the first time they are called.
configure({ locale: 'es', linkComponent: Link });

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
