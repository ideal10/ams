<?php

namespace App\Organization\Http\Controllers\Api\Treasury;

use App\Http\Controllers\Controller;
use App\Organization\Services\Legacy\UtilityServices\UtilityServiceLegacyData;
use App\Organization\Services\Treasury\PaymentProcessors\Ecollect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\Uid\Ulid;

class CreatePayment extends Controller
{
    public function __construct(
        protected UtilityServiceLegacyData $utilityService,
        protected Ecollect $ecollect
    ) {}

    public function __invoke(Request $request)
    {
        $data = $this->utilityService->getLegacyData();

        $record = $data->firstWhere('total_amount', '>', 0);

        $ulid = Ulid::generate();

        $references = [
            'CC',
            $record->name,
            $record->identification_document,
            'CC',
            $record->user_code
        ];

        $response = $this->ecollect->createTransactionPayment(
            $ulid,
            1,//$record->total_amount,
            $ulid,
            new Carbon($record->due_date, 'America/Bogota'),
            $references
        );

        return response()->json([$response['eCollectUrl'], $references, $record]);
    }
}
