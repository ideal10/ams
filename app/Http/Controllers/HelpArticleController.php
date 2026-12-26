<?php

namespace App\Http\Controllers;

use App\FinancieroModules;
use App\Http\Controllers\Concerns\ReordersRecords;
use App\Http\Controllers\Concerns\UploadsEditorImages;
use App\Http\Requests\StoreHelpArticleRequest;
use App\Http\Requests\UpdateHelpArticleRequest;
use App\Site\Models\HelpArticle;
use App\Site\Models\HelpModule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The articles of a help module (its page, opened from the Ayuda list): the
 * help Financiero's users read. A new article starts as a draft; only
 * published ones reach Financiero.
 */
class HelpArticleController extends Controller
{
    use ReordersRecords, UploadsEditorImages;

    /** The module's page (double click on the Ayuda list): its articles, in order. */
    public function index(HelpModule $helpModule): Response
    {
        return Inertia::render('help-articles/Index', [
            'module' => [
                'id' => $helpModule->id,
                'name' => $helpModule->name,
                'financieroModule' => FinancieroModules::name($helpModule->financiero_module_id),
            ],
            'articles' => $helpModule->articles()->ordered()->get()->map(fn (HelpArticle $article): array => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'published' => $article->published,
            ]),
        ]);
    }

    /** "Nuevo artículo" on a module's page starts in that module. */
    public function create(Request $request): Response
    {
        $module = HelpModule::findOrFail($request->integer('module'));

        return Inertia::render('help-articles/Form', [
            'article' => null,
            'module' => $module->only('id', 'name'),
            'modules' => $this->moduleOptions(),
        ]);
    }

    public function store(StoreHelpArticleRequest $request): RedirectResponse
    {
        $article = HelpArticle::create([...$request->validated(), 'published' => $request->boolean('published')]);

        return to_route('admin.help-modules.show', $article->help_module_id)->with('admin.status', __('Artículo creado.'));
    }

    public function edit(HelpArticle $helpArticle): Response
    {
        return Inertia::render('help-articles/Form', [
            'article' => $helpArticle->only('id', 'help_module_id', 'title', 'slug', 'content', 'published'),
            'module' => $helpArticle->module->only('id', 'name'),
            'modules' => $this->moduleOptions(),
        ]);
    }

    public function update(UpdateHelpArticleRequest $request, HelpArticle $helpArticle): RedirectResponse
    {
        $data = [...$request->validated(), 'published' => $request->boolean('published')];

        // Moved to another module: it goes to the end of that module's list.
        if ((int) $data['help_module_id'] !== $helpArticle->help_module_id) {
            $data['order'] = (int) HelpArticle::max('order') + 1;
        }

        $helpArticle->update($data);

        return to_route('admin.help-modules.show', $helpArticle->help_module_id)->with('admin.status', __('Artículo actualizado.'));
    }

    public function destroy(HelpArticle $helpArticle): RedirectResponse
    {
        $helpArticle->delete();

        return to_route('admin.help-modules.show', $helpArticle->help_module_id)->with('admin.status', __('Artículo eliminado.'));
    }

    /** Publishes a draft or takes a published article back to draft. */
    public function toggle(HelpArticle $helpArticle): RedirectResponse
    {
        $helpArticle->update(['published' => ! $helpArticle->published]);

        return to_route('admin.help-modules.show', $helpArticle->help_module_id);
    }

    /** The ↑↓ arrows of one module's list: `ids` are that module's articles. */
    public function reorder(Request $request): RedirectResponse
    {
        $this->saveManualOrder($request, HelpArticle::class);

        return back();
    }

    /** "Insertar imagen" in the content editor. */
    public function uploadImage(Request $request): JsonResponse
    {
        return $this->storeEditorImage($request, HelpArticle::class);
    }

    /** @return list<array{id: int, name: string}> */
    private function moduleOptions(): array
    {
        return HelpModule::ordered()->get(['id', 'name'])->map->only('id', 'name')->all();
    }
}
