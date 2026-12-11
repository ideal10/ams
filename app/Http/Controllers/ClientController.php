<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReordersRecords;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Site\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contenido → Clientes: the logos of the Site home grid and the "Nosotros"
 * carousel. Entities and product links may show a client's logo too.
 */
class ClientController extends Controller
{
    use ReordersRecords;

    public function index(): Response
    {
        $clients = Client::ordered()->with(['entities:id,name,client_id', 'entityLinks:id,name,entity_id,client_id', 'entityLinks.entity:id,name'])->get();

        return Inertia::render('clients/Index', [
            'clients' => $clients->map(fn (Client $client): array => [
                'id' => $client->id,
                'name' => $client->name,
                'img' => $client->img_url,
                'extra' => (bool) $client->extra,
                'deleteWarning' => static::deleteWarning($client),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('clients/Form', ['client' => null]);
    }

    public function store(StoreClientRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'extra']);
        $data['extra'] = $data['extra'] ?? false;
        $data['img'] = $request->file('image')->store('clients', 'public');
        $data['original_name'] = $request->file('image')->getClientOriginalName();

        Client::create($data);

        return to_route('admin.clients.index')->with('admin.status', __('Cliente creado.'));
    }

    public function edit(Client $client): Response
    {
        return Inertia::render('clients/Form', [
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'extra' => (bool) $client->extra,
                'img' => $client->img ? $client->img_url : null,
                'fileName' => $client->img ? ($client->original_name ?? basename($client->img)) : null,
            ],
        ]);
    }

    public function update(UpdateClientRequest $request, Client $client): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'extra']);
        $data['extra'] = $data['extra'] ?? false;

        if ($request->hasFile('image')) {
            $client->deleteImgFile();
            $data['img'] = $request->file('image')->store('clients', 'public');
            $data['original_name'] = $request->file('image')->getClientOriginalName();
        }

        $client->update($data);

        return to_route('admin.clients.index')->with('admin.status', __('Cliente actualizado.'));
    }

    public function destroy(Client $client): RedirectResponse
    {
        $client->deleteImgFile();
        $client->delete();

        return to_route('admin.clients.index')->with('admin.status', __('Cliente eliminado.'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $this->saveManualOrder($request, Client::class);

        return to_route('admin.clients.index');
    }

    /** Entities and product links using this logo lose it on delete: said in the delete modal. */
    private static function deleteWarning(Client $client): ?string
    {
        $logoUsers = $client->logoUsers();

        if ($logoUsers === []) {
            return null;
        }

        return trans_choice(
            'Este cliente se usa como logo en :count entidad o subentidad: :names. Al eliminarlo, se quedará sin logo.|Este cliente se usa como logo en :count entidades o subentidades: :names. Al eliminarlo, se quedarán sin logo.',
            count($logoUsers),
            ['names' => count($logoUsers) > 3
                ? __(':names y :count más', ['names' => implode(', ', array_slice($logoUsers, 0, 3)), 'count' => count($logoUsers) - 3])
                : implode(', ', $logoUsers)],
        );
    }
}
