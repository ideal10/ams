<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Site\Models\Client;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\ProductModule;
use App\Site\Models\Service;
use App\Site\Models\SupportPhone;
use App\Site\Support\ContactSpamFilter;
use App\Site\Support\Icons;
use App\Site\Support\IntegrationDiagram;
use App\Site\Support\Markdown;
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
            // When the page was opened, signed: the spam filter's timer.
            'formToken' => ContactSpamFilter::token(),
            // The data policy the form asks to accept; null while none is in force.
            'privacyVersion' => PrivacyPolicyVersion::current()?->number,
        ]);
    }

    /** Política de tratamiento de datos: the version in force (404 without one). */
    public function privacyPolicy(): Response
    {
        $policy = PrivacyPolicyVersion::current() ?? abort(404);

        $content = Markdown::withSectionAnchors($policy->html());

        return Inertia::render('PrivacyPolicy', [
            'publishedAt' => $policy->published_at->clone()->setTimezone(config('app.user_timezone'))->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y'),
            'html' => $content['html'],
            // One entry per section (## heading), for the page's index.
            'toc' => $content['toc'],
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
