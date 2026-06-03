<?php

namespace App\Private\Services\Financiero;

use App\Private\Models\FinancieroUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FinancieroAudit
{
    protected string $table;

    protected string $function_table;

    protected string $function_id_column;

    protected \DateTimeZone|string|null $tz;

    public function __construct(string $table, string $function_table, string $function_id_column, \DateTimeZone|string|null $tz = null)
    {
        $this->table = $table;
        $this->function_table = $function_table;
        $this->function_id_column = $function_id_column;
        $this->tz = $tz;
    }

    public function insert(Request $request, string $strAccion, string $strConsecutivo, string $nombreFuncion): void
    {
        $DB = tenant()->legacyDatabase();

        try {
            // $strAccion = strClean(ucwords(strtolower($strAccion)));
            $strAccion = ucwords(strtolower($strAccion));
            $nombreFuncion = ucwords(strtolower($nombreFuncion));

            $intFuncion = $DB->table($this->function_table)->where('nombre', $nombreFuncion)->first()?->id;

            if ($intFuncion === null) {
                $intFuncion = ($DB->table($this->function_table)->max('id') ?? 0) + 1;
                $DB->table($this->function_table)->insert(['id' => $intFuncion, 'nombre' => $nombreFuncion]);
            }

            $usuario = FinancieroUser::findByUsername($DB, $request->user()?->username);

            $maxId = $DB->table($this->table)->max('id') ?? 0;

            $DB->table($this->table)->insert([
                'id' => $maxId + 1,
                $this->function_id_column => $intFuncion,
                'accion' => $strAccion,
                'cedula' => $usuario?->cc_usu,
                'usuario' => $usuario?->usu_usu,
                'ip' => $request->ip(),
                'fecha_hora' => now($this->tz)->format('Y-m-d H:i:s.v'),
                'consecutivo' => $strConsecutivo,
            ]);
        } catch (\Exception $e) {
            Log::error('LegacyAudit insert exception: '.$e->getMessage());
        } finally {
            tenant()->legacyDatabaseClose();
        }
    }
}
