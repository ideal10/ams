import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import { ActionsPlugin } from '@/shared/actions_plugin';
import { PrintPlugin } from '@/shared/format_plugin';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import 'bootstrap';
import type { DefineComponent } from 'vue';

window.Pusher = Pusher;
window.Echo = new Echo({
    broadcaster: 'pusher',
    key: window.BroadcastConfig.key ?? '',
    cluster: window.BroadcastConfig.cluster ?? 'mt1',
    wsHost: window.BroadcastConfig.host ?? undefined,
    wsPort: window.BroadcastConfig.port,
    wssPort: window.BroadcastConfig.port,
    forceTLS: window.BroadcastConfig.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
});

createInertiaApp({
    id: 'public-app',
    resolve: name => {
        const pages = import.meta.glob<DefineComponent>('./public/pages/**/*.vue', { eager: true });
        return pages[`./public/pages/${name}.vue`];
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
