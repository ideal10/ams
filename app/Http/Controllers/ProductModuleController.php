<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReordersRecords;
use App\Http\Controllers\Concerns\UploadsEditorImages;
use App\Http\Requests\StoreProductModuleRequest;
use App\Http\Requests\UpdateProductModuleRequest;
use App\Site\Models\ProductModule;
use App\Site\Support\Icons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contenido → Componentes: the product modules of the Site (home diagram,
 * Ideal.10 page and one page each at /componentes/{slug}).
 */
class ProductModuleController extends Controller
{
    use ReordersRecords, UploadsEditorImages;

    public function index(): Response
    {
        return Inertia::render('product-modules/Index', [
            'productModules' => ProductModule::ordered()->get()->map(fn (ProductModule $productModule): array => [
                'id' => $productModule->id,
                'slug' => $productModule->slug,
                'name' => $productModule->name,
                'iconSvg' => Icons::svg($productModule->icon),
                'iconLabel' => Icons::label($productModule->icon),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('product-modules/Form', ['productModule' => null] + ServiceController::iconPicker(null));
    }

    public function store(StoreProductModuleRequest $request): RedirectResponse
    {
        ProductModule::create($this->mapInput($request->validated()));

        return to_route('admin.product-modules.index')->with('admin.status', __('Componente creado.'));
    }

    public function edit(ProductModule $productModule): Response
    {
        return Inertia::render('product-modules/Form', [
            'productModule' => $productModule->only('id', 'slug', 'name', 'body', 'icon', 'wide', 'content'),
        ] + ServiceController::iconPicker($productModule->icon));
    }

    public function update(UpdateProductModuleRequest $request, ProductModule $productModule): RedirectResponse
    {
        $productModule->update($this->mapInput($request->validated()));

        return to_route('admin.product-modules.index')->with('admin.status', __('Componente actualizado.'));
    }

    public function destroy(ProductModule $productModule): RedirectResponse
    {
        $productModule->delete();

        return to_route('admin.product-modules.index')->with('admin.status', __('Componente eliminado.'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $this->saveManualOrder($request, ProductModule::class);

        return to_route('admin.product-modules.index');
    }

    /** "Insertar imagen" in the content editor. */
    public function uploadImage(Request $request): JsonResponse
    {
        return $this->storeEditorImage($request, ProductModule::class);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mapInput(array $data): array
    {
        $data['wide'] = $data['wide'] ?? false;

        return $data;
    }
}
