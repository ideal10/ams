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
    key: import.meta.env.VITE_PUSHER_APP_KEY,
    cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER ?? 'mt1',
    wsHost: import.meta.env.VITE_PUSHER_HOST,
    wsPort: import.meta.env.VITE_PUSHER_PORT ? Number(import.meta.env.VITE_PUSHER_PORT) : 6001,
    wssPort: import.meta.env.VITE_PUSHER_PORT ? Number(import.meta.env.VITE_PUSHER_PORT) : 6001,
    forceTLS: import.meta.env.VITE_PUSHER_SCHEME === 'https',
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
});

createInertiaApp({
    id: 'counter-app',
    resolve: name => {
        const pages = import.meta.glob<DefineComponent>('./counter/pages/**/*.vue', { eager: true });
        return pages[`./counter/pages/${name}.vue`];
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
