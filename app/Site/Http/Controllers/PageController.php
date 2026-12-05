<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Site\Models\Client;
use App\Site\Models\ProductModule;
use App\Site\Models\Service;
use App\Site\Models\SupportPhone;
use App\Site\Support\Icons;
use App\Site\Support\IntegrationDiagram;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** The Site's fixed pages; their content comes from the Admin's site tables. */
class PageController extends Controller
{
    public function home(): Response
    {
        $productModules = ProductModule::ordered()->get();

        return Inertia::render('Home', [
            'services' => Service::ordered()->get()->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'iconSvg' => Icons::svg($service->svg),
            ]),
            'clients' => static::clients(Client::home()->ordered()->get()),
            'clientCount' => Client::count(),
            'phones' => static::activePhones(),
            'productModules' => $productModules->map->publicData(),
            'diagram' => IntegrationDiagram::layout($productModules->count()),
        ]);
    }

    public function about(): Response
    {
        return Inertia::render('About', [
            'tickerClients' => static::clients(Client::ordered()->get()),
        ]);
    }

    public function contact(): Response
    {
        return Inertia::render('Contact', [
            'phones' => static::activePhones(),
        ]);
    }

    public function ideal10(): Response
    {
        return Inertia::render('Ideal10', [
            'productModules' => ProductModule::ordered()->get()->map->publicData(),
        ]);
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @return Collection<int, array{id: int, name: string, img: ?string}>
     */
    private static function clients(Collection $clients): Collection
    {
        return $clients->map(fn (Client $client): array => [
            'id' => $client->id,
            'name' => $client->name,
            'img' => $client->img_url,
        ])->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function activePhones(): Collection
    {
        return SupportPhone::active()->ordered()->get()->map->publicData()->values();
    }
}
