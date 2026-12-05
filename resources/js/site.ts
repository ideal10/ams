import { createInertiaApp } from '@inertiajs/vue3';
import { createSSRApp, h } from 'vue';
import type { DefineComponent } from 'vue';

// Site (marketing pages): hydrates the HTML rendered on the server by
// ssr.ts. Only the Site's pages are bundled here.
createInertiaApp({
    title: (title) => title,
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./site/pages/**/*.vue');

        return pages[`./site/pages/${name}.vue`]();
    },
    setup({ el, App, props, plugin }) {
        createSSRApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: { color: '#059669' },
});
