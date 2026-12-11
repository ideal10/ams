<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReordersRecords;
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
    use ReordersRecords;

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

    /**
     * "Insertar imagen" in the content editor: stores the image on the
     * public disk and returns the Markdown to insert. Not SVG: an SVG can
     * carry scripts.
     */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(
            ['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            [
                'image.mimes' => __('La imagen debe ser JPG, PNG o WEBP.'),
                'image.max' => __('La imagen no puede pesar más de 2 MB.'),
            ],
        );

        $file = $request->file('image');
        // A relative URL, so the content works on every host the Site is served on.
        $url = '/storage/'.$file->store(ProductModule::IMAGE_DIRECTORY, 'public');

        // Each upload also tidies up images uploaded earlier but never saved
        // into a product module (the scheduled prune does it daily too).
        ProductModule::pruneUnusedImages();

        return response()->json([
            'url' => $url,
            'markdown' => '!['.$this->imageAltText($file->getClientOriginalName()).']('.$url.')',
        ]);
    }

    /**
     * Alt text for an inserted image, from its file name:
     * "tabla_presupuesto-2024.png" → "tabla presupuesto 2024".
     */
    private function imageAltText(string $fileName): string
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $name = preg_replace('/[\[\]()]+/', '', $name);
        $name = trim((string) preg_replace('/[\s_-]+/u', ' ', (string) $name));

        return $name !== '' ? $name : __('Descripción de la imagen');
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
