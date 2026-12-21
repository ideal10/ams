import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { startEcho } from '@/counter/echo';
import 'bootstrap-icons/font/bootstrap-icons.css';
import type { DefineComponent } from 'vue';

// Counter in the IDEAL.10 Tailwind design, for tenants with `counter-restyle`
// on (App\Counter\Http\Middleware\HandleInertiaRequests picks the root view).
// The page names are the Bootstrap bundle's (counter.ts), so the controllers
// render the same component either way; the pages live under counter/tailwind.
startEcho();

createInertiaApp({
    id: 'counter-app',
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./counter/tailwind/pages/**/*.vue', { eager: true });

        return pages[`./counter/tailwind/pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: { color: '#059669' },
});
