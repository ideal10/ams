<?php

namespace App\Private\Services\Financiero;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FinancieroAudit
{
    public function __construct(
        protected string $table,
        protected string $function_table,
        protected string $function_id_column,
        protected \DateTimeZone|string|null $tz = null
    ) {}

    public function insert(Request $request, string $strAccion, string $strConsecutivo, string $nombreFuncion): void
    {
        try {
            app(FinancieroApiClient::class)->post('/audit-entries', [
                'table' => $this->table,
                'function_table' => $this->function_table,
                'function_id_column' => $this->function_id_column,
                'accion' => $strAccion,
                'consecutivo' => $strConsecutivo,
                'nombre_funcion' => $nombreFuncion,
                'username' => $request->user()?->username,
                'ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::error('FinancieroAudit insert exception: '.$e->getMessage());
        }
    }
}
