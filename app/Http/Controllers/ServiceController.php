<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReordersRecords;
use App\Http\Requests\StoreServiceRequest;
use App\Http\Requests\UpdateServiceRequest;
use App\Site\Models\Service;
use App\Site\Support\Icons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contenido → Servicios: the cards of the Site home's services grid.
 */
class ServiceController extends Controller
{
    use ReordersRecords;

    public function index(): Response
    {
        return Inertia::render('services/Index', [
            'services' => Service::ordered()->get()->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'iconSvg' => Icons::svg($service->svg),
                'iconLabel' => Icons::label($service->svg),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('services/Form', ['service' => null] + static::iconPicker(null));
    }

    public function store(StoreServiceRequest $request): RedirectResponse
    {
        Service::create($request->validated());

        return to_route('admin.services.index')->with('admin.status', __('Servicio creado.'));
    }

    public function edit(Service $service): Response
    {
        return Inertia::render('services/Form', [
            'service' => $service->only('id', 'name', 'description', 'svg'),
        ] + static::iconPicker($service->svg));
    }

    public function update(UpdateServiceRequest $request, Service $service): RedirectResponse
    {
        $service->update($request->validated());

        return to_route('admin.services.index')->with('admin.status', __('Servicio actualizado.'));
    }

    public function destroy(Service $service): RedirectResponse
    {
        $service->delete();

        return to_route('admin.services.index')->with('admin.status', __('Servicio eliminado.'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $this->saveManualOrder($request, Service::class);

        return to_route('admin.services.index');
    }

    /**
     * What the icon picker (IconPicker.vue) needs: the featured icons and
     * the one already chosen.
     *
     * @return array{iconFeatured: array<string, array{svg: string, label: string}>, iconSelected: array{key: string|null, svg: string, label: string}}
     */
    public static function iconPicker(?string $selected): array
    {
        $selected = Icons::exists($selected) ? $selected : null;

        return [
            'iconFeatured' => Icons::featured(),
            'iconSelected' => [
                'key' => $selected,
                'svg' => $selected ? Icons::svg($selected) : '',
                'label' => $selected ? Icons::label($selected) : '',
            ],
        ];
    }
}
