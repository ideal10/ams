<?php

namespace App\Http\Controllers;

use App\AdminNavigation;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Site\Models\EntityLink;
use App\Site\Models\InterestLink;
use App\Site\Models\SupportPhone;
use App\Site\Support\SiteHealth;
use App\Site\Support\VisitStats;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Admin's home (ported from ideal-10.com): the entity search, the Site
 * visits, the recent changes, the Site health checks and the section counts,
 * all from the sections this user may open.
 */
class DashboardController extends Controller
{
    /** Model attribute used as the title in the recent changes. */
    private const TITLE_FIELDS = [
        InterestLink::class => 'title',
        SupportPhone::class => 'number',
    ];

    public function index(Request $request): Response
    {
        /** @var AdminUser $user */
        $user = $request->user();

        // Only the sections this user may open whose pages exist.
        $groups = array_values(array_filter(array_map(fn (array $group): array => [
            ...$group,
            'items' => array_values(array_filter($group['items'], fn (array $item): bool => AdminNavigation::href($item) !== null && ! ($item['external'] ?? false))),
        ], AdminNavigation::groupsFor($user)), fn (array $group): bool => $group['items'] !== []));

        $items = collect($groups)->flatMap(fn (array $group): array => $group['items']);
        $counted = $items->filter(fn (array $item): bool => isset($item['model']));
        $counts = $counted->mapWithKeys(fn (array $item): array => [$item['index'] => $this->count($item['model'])]);

        return Inertia::render('Dashboard', [
            'today' => now()->format('d/m/Y'),
            'totalItems' => $counts->sum(),
            'groups' => array_map(fn (array $group): array => [
                'label' => $group['label'],
                'items' => array_map(fn (array $item): array => [
                    'href' => AdminNavigation::href($item),
                    'icon' => $item['icon'],
                    'label' => $item['label'],
                    'count' => $counts[$item['index']] ?? null,
                ], $group['items']),
            ], $groups),
            'recent' => $this->recent($user, $counted),
            'health' => array_values(array_map(fn (array $check): array => [
                'href' => route($check['route']),
                'ok' => $check['ok'],
                'title' => $check['title'],
                'detail' => $check['detail'],
            ], array_filter(SiteHealth::checks(), fn (array $check): bool => $items->contains('index', $check['route'])))),
            'visits' => $this->visits(new VisitStats(30)),
            // The entity search needs the entities section.
            'search' => $user->can('entities.view') ? $this->search($user->can('entities.update')) : null,
        ]);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function count(string $model): int
    {
        // Admin roles only: the Office roles live in the tenants' databases.
        return $model === UserController::adminRoles()->getModel()::class
            ? UserController::adminRoles()->count()
            : $model::query()->count();
    }

    /**
     * The last records created or edited in the sections with a model.
     * Without "update" an entry opens the section's list.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return list<array{href: string, icon: string, title: string, label: string, date: string}>
     */
    private function recent(AdminUser $user, Collection $items): array
    {
        return $items
            ->filter(fn (array $item): bool => $item['recent'] ?? true)
            ->flatMap(function (array $item) use ($user): Collection {
                $titleField = self::TITLE_FIELDS[$item['model']] ?? 'name';
                $canEdit = $user->can($item['permission'].'.update');
                $editRoute = $item['edit'] ?? str_replace('.index', '.edit', $item['index']);

                return $item['model']::query()->latest('updated_at')->take(5)->get()
                    ->map(fn (Model $model): array => [
                        'href' => $canEdit ? route($editRoute, $model) : AdminNavigation::href($item),
                        'icon' => $item['icon'],
                        'title' => (string) $model->getAttribute($titleField),
                        'label' => $item['label'],
                        'updated_at' => $model->getAttribute('updated_at'),
                    ]);
            })
            ->sortByDesc('updated_at')
            ->take(8)
            ->map(fn (array $entry): array => [
                ...collect($entry)->except('updated_at')->all(),
                'date' => $entry['updated_at']->format('d/m/Y H:i'),
            ])
            ->values()
            ->all();
    }

    /**
     * The "Entrar a una entidad" search: one row per product link, or one per
     * entity without links (leading to its edit page to add them), with
     * lowercase, accent-free text to match; and the entity shortcuts.
     *
     * @return array{rows: list<array<string, mixed>>, entities: list<array<string, mixed>>}
     */
    private function search(bool $canEditEntities): array
    {
        /** @var EloquentCollection<int, Entity> $entities */
        $entities = Entity::with(['client', 'links.client'])->orderBy('name')->get();
        $normalize = fn (string $text): string => Str::lower(Str::ascii($text));

        // An entity without links leads to its edit page, so it is only
        // listed for those who can edit entities.
        $rows = $entities->flatMap(fn (Entity $entity): Collection|array => $entity->links->isEmpty()
            ? ($canEditEntities ? [[
                'key' => 'e'.$entity->id,
                'text' => $normalize($entity->name.' '.$entity->slug),
                'href' => route('admin.entities.edit', $entity),
                'logo' => static::entityLogo($entity),
                'name' => $entity->name,
                'entity' => null,
                'host' => null,
            ]] : [])
            : $entity->links->map(fn (EntityLink $link): array => [
                'key' => 'l'.$link->id,
                'text' => $normalize($link->name.' '.$entity->name.' '.$link->host()),
                'href' => $link->href,
                'logo' => static::linkLogo($link),
                'name' => $link->name,
                'entity' => $entity->name,
                'host' => $link->host(),
            ])
        )->values()->all();

        return [
            'rows' => $rows,
            'entities' => $entities->map(fn (Entity $entity): array => ['id' => $entity->id, 'name' => $entity->name, 'logo' => static::entityLogo($entity)])->values()->all(),
        ];
    }

    /**
     * @return array{name: string, url: string|null, initials: string}
     */
    private static function entityLogo(Entity $entity): array
    {
        return ['name' => $entity->name, 'url' => $entity->logo_url, 'initials' => $entity->initials];
    }

    /**
     * A product link shows its client's logo, or its initials.
     *
     * @return array{name: string, url: string|null, initials: string}
     */
    private static function linkLogo(EntityLink $link): array
    {
        return [
            'name' => $link->name,
            'url' => $link->client?->img_url,
            'initials' => (new Entity)->forceFill(['name' => $link->name])->initials,
        ];
    }

    /**
     * Figures for the "Visitas del sitio" card (last 30 days against the 30
     * before), ready to draw.
     *
     * @return array<string, mixed>
     */
    private function visits(VisitStats $stats): array
    {
        if (! $stats->hasData()) {
            return ['has' => false, 'days' => $stats->days];
        }

        $daily = $stats->daily();
        $totals = $stats->totals();
        $previous = $stats->totals(1);
        $max = max($daily->max('views'), 1);
        $step = 10 ** max(floor(log10($max)), 0);
        $top = collect([1, 2, 5, 10])->map(fn (int $multiple): float|int => $multiple * $step)->first(fn (float|int $value): bool => $value >= $max);

        $change = function (int $now, int $before): ?array {
            if ($before === 0) {
                return null;
            }
            $percent = (int) round(100 * ($now - $before) / $before);

            return ['pct' => abs($percent), 'up' => $percent >= 0];
        };

        $devices = $stats->devices();
        $lists = [
            ['title' => __('Páginas más vistas'), 'rows' => $stats->topPages()],
            ['title' => __('De dónde llegan'), 'rows' => $stats->sources()],
            ['title' => __('Dispositivos'), 'rows' => collect([
                ['label' => __('Celular'), 'count' => $devices['mobile'], 'suffix' => '%'],
                ['label' => __('Computador'), 'count' => $devices['desktop'], 'suffix' => '%'],
                ['label' => __('Tablet'), 'count' => $devices['tablet'], 'suffix' => '%'],
            ])],
        ];

        return [
            'has' => true,
            'days' => $stats->days,
            'tiles' => array_map(fn (array $tile): array => [
                'label' => $tile['label'],
                'value' => number_format($totals[$tile['key']], 0, ',', '.'),
                'delta' => $change($totals[$tile['key']], $previous[$tile['key']]),
            ], [
                ['key' => 'views', 'label' => __('Páginas vistas')],
                ['key' => 'visitors', 'label' => __('Visitantes')],
                ['key' => 'whatsapp', 'label' => __('Clics en WhatsApp')],
            ]),
            'top' => $top,
            'half' => $top / 2,
            'bars' => $daily->map(fn (array $day): array => [
                'label' => $day['date']->translatedFormat('j M').': '.trans_choice(':count página vista|:count páginas vistas', $day['views']),
                'height' => $day['views'] > 0 ? max(100 * $day['views'] / $top, 1.5) : null,
                'date' => $day['date']->translatedFormat('D j M'),
                'detail' => trans_choice(':count página vista|:count páginas vistas', $day['views']).' · '.trans_choice(':count visitante|:count visitantes', $day['visitors']),
                'views' => $day['views'],
                'visitors' => $day['visitors'],
            ])->values(),
            'axis' => [
                'first' => $daily->first()['date']->translatedFormat('j M'),
                'middle' => $daily[intdiv($daily->count(), 2)]['date']->translatedFormat('j M'),
            ],
            'lists' => array_map(function (array $list): array {
                $listMax = max(collect($list['rows'])->max('count'), 1);

                return [
                    'title' => $list['title'],
                    'rows' => collect($list['rows'])->map(fn (array $row): array => [
                        'label' => $row['label'],
                        'count' => $row['count'],
                        'suffix' => $row['suffix'] ?? '',
                        'width' => 100 * $row['count'] / $listMax,
                    ])->values(),
                ];
            }, $lists),
        ];
    }
}
