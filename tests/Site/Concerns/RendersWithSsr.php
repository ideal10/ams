<?php

namespace Tests\Site\Concerns;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Renders the Site pages with the real SSR bundle (bootstrap/ssr/ssr.js, from
 * `npm run build`), so tests see the HTML that search engines and link
 * previews get. Each parallel test process starts its own node server, on its
 * own port, and stops it when PHP exits. Tests are skipped when the bundle is missing.
 */
trait RendersWithSsr
{
    private static ?Process $ssrServer = null;

    private const int SSR_BASE_PORT = 13799;

    protected function setUpRendersWithSsr(): void
    {
        $bundle = base_path('bootstrap/ssr/ssr.js');

        if (! is_file($bundle)) {
            $this->markTestSkipped('No SSR bundle: run `npm run build` first.');
        }

        if (! static::$ssrServer?->isRunning()) {
            static::$ssrServer = new Process(['node', $bundle], base_path(), ['INERTIA_SSR_PORT' => $this->ssrPort()]);
            static::$ssrServer->start();
            register_shutdown_function(fn () => static::$ssrServer?->stop(1));

            $deadline = microtime(true) + 10;
            while (! $this->ssrIsUp() && microtime(true) < $deadline) {
                usleep(50_000);
            }
        }

        config([
            'inertia.ssr.enabled' => true,
            'inertia.ssr.url' => 'http://127.0.0.1:'.$this->ssrPort(),
            'inertia.ssr.throw_on_error' => true,
        ]);
    }

    /**
     * A Site path as the pages link it: Wayfinder bakes the route's domain in,
     * without the scheme ("/nosotros" → "//localhost/nosotros").
     */
    protected function siteHref(string $path): string
    {
        return '//'.parse_url(url('/'), PHP_URL_HOST).($path === '/' ? '' : $path);
    }

    /**
     * A Site path as an Inertia `<Link>` renders it: the Link resolves the
     * Wayfinder URL against the current page, so it gains the scheme
     * ("/nosotros" → "http://localhost/nosotros", "/" → "http://localhost/").
     */
    protected function siteLinkHref(string $path): string
    {
        return rtrim(url('/'), '/').'/'.ltrim($path, '/');
    }

    private function ssrPort(): int
    {
        return self::SSR_BASE_PORT + (int) ($_SERVER['TEST_TOKEN'] ?? 0);
    }

    private function ssrIsUp(): bool
    {
        try {
            return Http::timeout(1)->get('http://127.0.0.1:'.$this->ssrPort().'/health')->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
