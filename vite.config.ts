import { defaultAllowedOrigins, defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import path from 'path';

const env = loadEnv(process.env.NODE_ENV ?? 'development', process.cwd(), '');
const escapeRegExp = (value: string): string => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

// Site and Admin components (the IDEAL.10 design, ported from ideal-10.com),
// with the ideal10 components they share: kept apart so their template
// options don't change how Office and Counter compile.
const ideal10Components = /resources\/js\/(site|admin|shared\/ideal10)\/.*\.vue$/;

export default defineConfig({
    server: {
        // The dev server is called from every tenant host (<tenant>.APP_DOMAIN),
        // not only from APP_URL, which is all laravel-vite-plugin allows.
        cors: {
            origin: [
                defaultAllowedOrigins,
                ...(env.APP_URL ? [env.APP_URL] : []),
                ...(env.APP_DOMAIN ? [new RegExp(`^https?://([a-z0-9-]+\\.)*${escapeRegExp(env.APP_DOMAIN)}(:\\d+)?$`)] : []),
            ],
        },
    },
    // The SSR bundle carries its dependencies, so the production image only
    // needs the node binary to run it, not node_modules.
    ssr: { noExternal: true },
    plugins: [
        tailwindcss(),
        laravel({
            input: [
                'resources/css/admin.css',
                'resources/js/admin.ts',
                'resources/css/office-tailwind.css',
                'resources/js/office.ts',
                'resources/css/counter.scss',
                'resources/js/counter.ts',
                'resources/css/counter-tailwind.css',
                'resources/js/counter-tailwind.ts',
                'resources/css/site.css',
                'resources/js/site.ts',
                'resources/css/welcome.scss',
                'resources/js/welcome.ts',
                // The identity issuer's Blade sign-in pages.
                'resources/css/identity.css',
            ],
            // Server-side rendering of the Site only (resources/js/ssr.ts).
            ssr: 'resources/js/ssr.ts',
            refresh: true,
        }),
        vue({ exclude: ideal10Components }),
        vue({
            include: ideal10Components,
            template: {
                // Keep whitespace between inline elements, as ideal-10.com did,
                // so the pages render exactly as before the merge.
                compilerOptions: { whitespace: 'preserve' },
                transformAssetUrls: {
                    // Leave /assets/... and other absolute URLs alone (not imported through Vite).
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder(),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
        },
    },
    css: {
        preprocessorOptions: {
            scss: {
                silenceDeprecations: [
                    'import',
                    'color-functions',
                    'global-builtin',
                ],
            },
        },
    },
});
