<?php

namespace App\Office\Http\Controllers\Api\Financiero\Content;

use App\Http\Controllers\Controller;
use App\Site\Models\HelpArticle;
use App\Site\Models\HelpModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The help Ideal 10 writes in the Admin for the users of every Financiero.
 * It is central content, the same for every entity. Only published articles
 * are served. When Financiero passes ?financiero_modules=1,4 (the modules the
 * user can open), only the help of those modules and of the general ones (no
 * Financiero module) is served.
 */
class HelpController extends Controller
{
    private const SEARCH_LIMIT = 50;

    /**
     * The modules with their published articles, in the Admin's order; modules
     * without published articles are left out.
     */
    public function modules(Request $request): JsonResponse
    {
        $request->user()->tokenCan('content:read') || abort(403);

        $modules = $this->visibleModules($request)
            ->with(['articles' => fn ($query) => $query->published()->ordered()->select(['id', 'help_module_id', 'title', 'slug'])])
            ->ordered()
            ->get()
            ->filter(fn (HelpModule $module): bool => $module->articles->isNotEmpty())
            ->map(fn (HelpModule $module): array => [
                ...$this->moduleData($module),
                'articles' => $module->articles->map(fn (HelpArticle $article): array => $article->only('title', 'slug'))->values(),
            ])
            ->values();

        return response()->json(['data' => $modules]);
    }

    public function article(Request $request, string $slug): JsonResponse
    {
        $request->user()->tokenCan('content:read') || abort(403);

        $article = HelpArticle::published()
            ->where('slug', $slug)
            ->whereHas('module', fn (Builder $query) => $this->limitToFinancieroModules($query, $request))
            ->with('module')
            ->firstOrFail();

        return response()->json(['data' => [
            'title' => $article->title,
            'slug' => $article->slug,
            'module' => $this->moduleData($article->module),
            'html' => $article->contentHtml(),
            'updatedAt' => $article->updated_at?->toIso8601String(),
        ]]);
    }

    /** Published articles whose title or text contains `q`, titles first. */
    public function search(Request $request): JsonResponse
    {
        $request->user()->tokenCan('content:read') || abort(403);

        $term = trim((string) $request->query('q'));

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.addcslashes($term, '\\%_').'%';

        $articles = HelpArticle::published()
            ->whereHas('module', fn (Builder $query) => $this->limitToFinancieroModules($query, $request))
            ->where(fn (Builder $query) => $query->where('title', 'like', $like)->orWhere('content', 'like', $like))
            ->with('module')
            ->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [$like])
            ->orderBy('title')
            ->limit(self::SEARCH_LIMIT)
            ->get()
            ->map(fn (HelpArticle $article): array => [
                'title' => $article->title,
                'slug' => $article->slug,
                'module' => $this->moduleData($article->module),
            ]);

        return response()->json(['data' => $articles]);
    }

    /** @return Builder<HelpModule> */
    private function visibleModules(Request $request): Builder
    {
        return $this->limitToFinancieroModules(HelpModule::query(), $request);
    }

    /**
     * Without ?financiero_modules every module; with it, those modules and
     * the general ones. An empty value means a user with no modules: only
     * the general help.
     *
     * @param  Builder<HelpModule>  $query
     * @return Builder<HelpModule>
     */
    private function limitToFinancieroModules(Builder $query, Request $request): Builder
    {
        if (! $request->has('financiero_modules')) {
            return $query;
        }

        $ids = collect(explode(',', (string) $request->query('financiero_modules')))
            ->map(fn (string $id) => trim($id))
            ->filter(fn (string $id) => ctype_digit($id))
            ->map(fn (string $id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $query->where(fn (Builder $query) => $query->whereNull('financiero_module_id')->orWhereIn('financiero_module_id', $ids));
    }

    /** @return array{id: int, name: string, financieroModuleId: int|null} */
    private function moduleData(HelpModule $module): array
    {
        return [
            'id' => $module->id,
            'name' => $module->name,
            'financieroModuleId' => $module->financiero_module_id,
        ];
    }
}
