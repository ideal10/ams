<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Http\Controllers\Controller;
use App\Organization\Models\Tesoreria\PredialIgacUpdate;
use App\Organization\Jobs\Tesoreria\PredialIgacUpdateJob;
use App\Organization\Http\Requests\Tesoreria\StorePredialIgacUpdateRequest;
use Illuminate\Support\Facades\Storage;

class PredialIgacUpdateController extends Controller
{
    public function index()
    {
        return inertia('Tesoreria/PredialIgacUpdates/Index', [
            'predialIgacUpdates' => PredialIgacUpdate::with('user')->get()->toArray(),
        ]);
    }

    public function create()
    {
        return inertia('Tesoreria/PredialIgacUpdates/Create', ['types' => [
            ['value' => 'r1', 'name' => 'IGAC Anual R1'],
            //['value' => 'res', 'name' => 'Resolución IGAC'],
        ]]);
    }

    public function store(StorePredialIgacUpdateRequest $request)
    {
        $filename = $request->validated('file')->getClientOriginalName();
        $file = $request->validated('file')->store('predial_igac_updates');

        $update = PredialIgacUpdate::create([
            'filename' => $filename,
            'file' => $file,
            'type' => $request->validated('type')
        ]);

        PredialIgacUpdateJob::dispatch($update);

        return to_route('tesoreria.predial_igac_updates.show', $update->id);
    }

    public function show(PredialIgacUpdate $predialIgacUpdate)
    {
        return inertia('Tesoreria/PredialIgacUpdates/Show', [
            'predialIgacUpdate' => $predialIgacUpdate
                ->loadCount('predial_igac_update_details')
                ->load('predial_igac_update_details')
                ->toArray(),
        ]);
    }

    public function file(PredialIgacUpdate $predialIgacUpdate)
    {
        return Storage::download($predialIgacUpdate->file, $predialIgacUpdate->filename);
    }
}
