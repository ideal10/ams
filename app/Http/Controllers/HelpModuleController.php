<?php

namespace App\Http\Controllers;

use App\FinancieroModules;
use App\Http\Controllers\Concerns\ReordersRecords;
use App\Http\Requests\StoreHelpModuleRequest;
use App\Http\Requests\UpdateHelpModuleRequest;
use App\Site\Models\HelpModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ayuda de Financiero: the list of help modules, in the order Financiero
 * shows them. Each opens its page with its articles (HelpArticleController).
 */
class HelpModuleController extends Controller
{
    use ReordersRecords;

    public function index(): Response
    {
        return Inertia::render('help-modules/Index', [
            'modules' => HelpModule::ordered()->withCount('articles')->get()->map(fn (HelpModule $module): array => [
                'id' => $module->id,
                'name' => $module->name,
                'financieroModule' => FinancieroModules::name($module->financiero_module_id),
                'articlesCount' => $module->articles_count,
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('help-modules/Form', ['module' => null, 'financieroModules' => FinancieroModules::options()]);
    }

    public function store(StoreHelpModuleRequest $request): RedirectResponse
    {
        $module = HelpModule::create($request->validated());

        // Straight to the new module's page, to add its articles.
        return to_route('admin.help-modules.show', $module)->with('admin.status', __('Módulo de ayuda creado.'));
    }

    public function edit(HelpModule $helpModule): Response
    {
        return Inertia::render('help-modules/Form', [
            'module' => $helpModule->only('id', 'name', 'financiero_module_id'),
            'financieroModules' => FinancieroModules::options(),
        ]);
    }

    public function update(UpdateHelpModuleRequest $request, HelpModule $helpModule): RedirectResponse
    {
        $helpModule->update($request->validated());

        return to_route('admin.help-modules.show', $helpModule)->with('admin.status', __('Módulo de ayuda actualizado.'));
    }

    /** A module with articles is kept: its articles must be moved or deleted first. */
    public function destroy(HelpModule $helpModule): RedirectResponse
    {
        if ($helpModule->articles()->exists()) {
            return to_route('admin.help-modules.index')
                ->with('admin.status', __('No se puede eliminar un módulo que tiene artículos. Muévelos a otro módulo o elimínalos primero.'));
        }

        $helpModule->delete();

        return to_route('admin.help-modules.index')->with('admin.status', __('Módulo de ayuda eliminado.'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $this->saveManualOrder($request, HelpModule::class);

        return to_route('admin.help-modules.index');
    }
}
