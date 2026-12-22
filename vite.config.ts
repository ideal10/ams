import { defaultAllowedOrigins, defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import path from 'path';

const env = loadEnv(process.env.NODE_ENV ?? 'development', process.cwd(), '');
const escapeRegExp = (value: string): string => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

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
    plugins: [
        laravel({
            input: [
                'resources/css/admin.scss',
                'resources/js/admin.ts',
                'resources/css/private.scss',
                'resources/js/private.ts',
                'resources/css/public.scss',
                'resources/js/public.ts',
            ],
            refresh: true,
        }),
        vue(),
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
