<?php

namespace App\Private\Services\Financiero\HumanResources;

use App\Private\Models\HumanResources\PayrollSheet;
use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Non-blocking push of a payroll sheet upload/void audit entry into
 * Financiero's hum_auditoria table, which remains the system of record for
 * HR audit trails.
 */
class FinancieroPayrollSheetAudit
{
    public function post(Request $request, string $accion, PayrollSheet $payrollSheet): void
    {
        try {
            app(FinancieroApiClient::class)->post('/payroll-sheet-audit', [
                'accion' => $accion,
                'payroll_sheet_id' => $payrollSheet->id,
                'username' => $request->user()?->username,
                'ip' => $request->ip(),
            ]);
        } catch (Throwable $e) {
            Log::error('FinancieroPayrollSheetAudit post exception: '.$e->getMessage());
        }
    }
}
