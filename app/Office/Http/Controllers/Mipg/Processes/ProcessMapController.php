<?php

namespace App\Office\Http\Controllers\Mipg\Processes;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\QualityDocuments\QualityDocumentStatus;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Herramientas MIPG > Mapa de Procesos: the active processes, by class.
 */
class ProcessMapController extends Controller
{
    public function __invoke(): Response
    {
        $documents = QualityDocument::query()->where('status', '<>', QualityDocumentStatus::Repealed)->whereNotNull('quality_process_id')
            ->selectRaw('quality_process_id, count(*) as documents')->groupBy('quality_process_id')->pluck('documents', 'quality_process_id');

        return Inertia::render('mipg/process-map/Index', [
            'processes' => QualityProcess::query()->where('is_active', true)->orderBy('number')->get()->map(fn (QualityProcess $process): array => [
                ...$process->only(['number', 'name', 'prefix', 'dependency_name', 'owner_name']), 'classification' => $process->classification->value, 'documents' => (int) ($documents[$process->id] ?? 0),
            ])->all(),
        ]);
    }
}
