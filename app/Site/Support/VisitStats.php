<?php

namespace App\Site\Support;

use App\Site\Models\ProductModule;
use App\Site\Models\SiteVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Figures for the dashboard's "Visitas del sitio" card, from App\Site\Models\SiteVisit. */
class VisitStats
{
    public function __construct(public readonly int $days = 30) {}

    public function hasData(): bool
    {
        return SiteVisit::query()->exists();
    }

    public function from(int $periodsAgo = 0): Carbon
    {
        return today()->subDays($this->days * ($periodsAgo + 1) - 1);
    }

    public function to(int $periodsAgo = 0): Carbon
    {
        return today()->subDays($this->days * $periodsAgo);
    }

    /**
     * Views and unique visitors for each day of the period, oldest first, zero-filled.
     *
     * @return Collection<int, array{date: Carbon, views: int, visitors: int}>
     */
    public function daily(): Collection
    {
        $rows = SiteVisit::query()
            ->where('kind', 'view')
            ->whereBetween('visited_on', [$this->from(), $this->to()])
            ->selectRaw('visited_on, count(*) as views, count(distinct visitor) as visitors')
            ->groupBy('visited_on')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->visited_on)->toDateString());

        return collect(range(0, $this->days - 1))->map(function ($offset) use ($rows) {
            $date = $this->from()->addDays($offset);
            $row = $rows->get($date->toDateString());

            return ['date' => $date, 'views' => (int) ($row->views ?? 0), 'visitors' => (int) ($row->visitors ?? 0)];
        });
    }

    /**
     * Totals for the period and the one before it (for the change indicator).
     * Visitors are summed per day, since the visitor hash changes daily.
     *
     * @return array{views: int, visitors: int, whatsapp: int}
     */
    public function totals(int $periodsAgo = 0): array
    {
        $range = [$this->from($periodsAgo), $this->to($periodsAgo)];

        $perDay = SiteVisit::query()
            ->where('kind', 'view')
            ->whereBetween('visited_on', $range)
            ->selectRaw('count(*) as views, count(distinct visitor) as visitors')
            ->groupBy('visited_on')
            ->get();

        return [
            'views' => (int) $perDay->sum('views'),
            'visitors' => (int) $perDay->sum('visitors'),
            'whatsapp' => SiteVisit::query()->where('kind', 'whatsapp')->whereBetween('visited_on', $range)->count(),
        ];
    }

    /** @return Collection<int, array{label: string, count: int}> most viewed pages */
    public function topPages(int $limit = 5): Collection
    {
        $names = [
            '/' => __('Inicio'),
            '/nosotros' => __('¿Quiénes somos?'),
            '/ideal-10' => 'Ideal.10',
            '/contacto' => __('Contacto'),
            '/enlaces_de_interes' => __('Enlaces de interés'),
        ];
        $productModules = ProductModule::query()->pluck('name', 'slug');

        return $this->countBy('path', $limit)->map(fn ($row) => [
            'label' => $names[$row->value]
                ?? (str_starts_with((string) $row->value, '/componentes/') ? ($productModules[substr($row->value, 13)] ?? $row->value) : $row->value),
            'count' => $row->total,
        ]);
    }

    /** @return Collection<int, array{label: string, count: int}> where visitors came from, merged by source */
    public function sources(int $limit = 5): Collection
    {
        return $this->countBy('referrer_host', 50)
            ->groupBy(fn ($row) => static::sourceName($row->value))
            ->map(fn ($rows, $label) => ['label' => $label, 'count' => (int) $rows->sum('total')])
            ->sortByDesc('count')
            ->take($limit)
            ->values();
    }

    /** @return array{mobile: int, desktop: int, tablet: int} share of views, in % */
    public function devices(): array
    {
        $counts = $this->countBy('device', 3)->pluck('total', 'value');
        $total = max($counts->sum(), 1);

        return collect(['mobile', 'desktop', 'tablet'])
            ->mapWithKeys(fn ($device) => [$device => (int) round(100 * ($counts[$device] ?? 0) / $total)])
            ->all();
    }

    public static function sourceName(?string $host): string
    {
        return match (true) {
            $host === null => __('Directo o apps de mensajería'),
            (bool) preg_match('/(^|\.)google\./', $host) => 'Google',
            (bool) preg_match('/(^|\.)(facebook\.com|fb\.com|fb\.me)$/', $host) => 'Facebook',
            (bool) preg_match('/(^|\.)instagram\.com$/', $host) => 'Instagram',
            (bool) preg_match('/(^|\.)(linkedin\.com|lnkd\.in)$/', $host) => 'LinkedIn',
            (bool) preg_match('/(^|\.)(bing\.com|duckduckgo\.com|yahoo\.com)$/', $host) => __('Otros buscadores'),
            (bool) preg_match('/(^|\.)(t\.co|x\.com|twitter\.com)$/', $host) => 'X',
            (bool) preg_match('/(^|\.)(whatsapp\.com|wa\.me)$/', $host) => 'WhatsApp',
            default => $host,
        };
    }

    /** @return Collection<int, SiteVisit> rows with `value` and `total` */
    private function countBy(string $column, int $limit): Collection
    {
        return SiteVisit::query()
            ->where('kind', 'view')
            ->whereBetween('visited_on', [$this->from(), $this->to()])
            ->selectRaw("{$column} as value, count(*) as total")
            ->groupBy($column)
            ->orderByDesc('total')
            ->limit($limit)
            ->get();
    }
}
