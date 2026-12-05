<?php

namespace App\Site\Support;

use App\Site\Models\SiteVisit;
use Illuminate\Http\Request;

/**
 * Records public-site page views and WhatsApp clicks without cookies and
 * without storing personal data: the visitor is a hash of the IP, the user
 * agent, the app key and the date, so the same person is a new visitor every
 * day and the hash can't be turned back into an IP.
 *
 * Bots, link-preview fetchers (WhatsApp, Facebook…), browser prefetches and
 * signed-in Admin staff are not counted.
 */
class VisitTracker
{
    private const BOTS = '/bot|crawl|spider|slurp|scrape|facebookexternalhit|whatsapp|telegram|preview|curl|wget|python|httpclient|headless|lighthouse|pingdom|uptime|monitor/i';

    public static function shouldCount(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent !== ''
            && ! preg_match(self::BOTS, $agent)
            && ! $request->user('admin')
            && ! in_array(strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose'))), ['prefetch', 'prerender'], true);
    }

    public static function record(Request $request, string $kind = 'view', ?string $path = null): void
    {
        if (! static::shouldCount($request)) {
            return;
        }

        $today = now()->toDateString();

        SiteVisit::create([
            'kind' => $kind,
            'path' => mb_substr($path ?? '/'.ltrim($request->path(), '/'), 0, 255),
            'referrer_host' => static::externalReferrer($request),
            'device' => static::device((string) $request->userAgent()),
            'visitor' => substr(hash_hmac('sha256', $today.'|'.$request->ip().'|'.$request->userAgent(), (string) config('app.key')), 0, 16),
            'visited_on' => $today,
        ]);
    }

    /** Host of the page the visitor came from, or null for direct visits and the site's own pages. */
    public static function externalReferrer(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        if (! $host || strcasecmp($host, $request->getHost()) === 0) {
            return null;
        }

        return mb_substr(strtolower(preg_replace('/^www\./i', '', $host)), 0, 255);
    }

    /** Path of the site's own page a click came from (for the WhatsApp counter). */
    public static function internalReferrerPath(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer');

        if (parse_url($referer, PHP_URL_HOST) !== $request->getHost()) {
            return null;
        }

        return parse_url($referer, PHP_URL_PATH) ?: '/';
    }

    public static function device(string $agent): string
    {
        return match (true) {
            (bool) preg_match('/ipad|tablet|kindle|silk|(android(?!.*mobi))/i', $agent) => 'tablet',
            (bool) preg_match('/mobi|iphone|ipod|android|opera mini|iemobile/i', $agent) => 'mobile',
            default => 'desktop',
        };
    }
}
