/// <reference types="node" />
import { createInertiaApp } from '@inertiajs/vue3';
import createServer from '@inertiajs/vue3/server';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import type { DefineComponent } from 'vue';

// Server-side rendering of the Site (`php artisan inertia:start-ssr`). Only the
// Site's pages are in this bundle; the other subapps are never rendered here
// (see App\Site\Support\SiteSsrGateway). INERTIA_SSR_PORT changes the port
// (the tests start their own server).
createServer((page) => createInertiaApp({
    page,
    title: (title) => title,
    render: renderToString,
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./site/pages/**/*.vue');

        return pages[`./site/pages/${name}.vue`]();
    },
    setup({ App, props, plugin }) {
        return createSSRApp({ render: () => h(App, props) }).use(plugin);
    },
}), { port: Number(process.env.INERTIA_SSR_PORT) || 13714 });
