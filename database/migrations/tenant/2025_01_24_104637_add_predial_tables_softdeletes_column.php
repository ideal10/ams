<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function upColumn(string $table): void
    {
        if (! Schema::hasColumn($table, 'deleted_at')) {
            Schema::table($table, function (Blueprint $table) {
                $table->softDeletes()->after('updated_at');
            });
        }

        if (Schema::hasColumn($table, 'cancelado')) {
            foreach(DB::table($table)->where('cancelado', true)->get() as $row) {
                DB::table($table)->where('id', $row->id)->update(['deleted_at' => now()]);
            }

            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('cancelado');
            });
        }
    }

    private function downColumn(string $table): void
    {
        if (! Schema::hasColumn($table, 'cancelado')) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('cancelado')->default(false)->after('updated_at');
            });
        }

        if (Schema::hasColumn($table, 'deleted_at')) {
            foreach(DB::table($table)->whereNotNull('deleted_at')->get() as $row) {
                DB::table($table)->where('id', $row->id)->update(['cancelado' => true]);
            }

            Schema::table($table, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }

    public function up(): void
    {
        $this->upColumn('predios');
        $this->upColumn('predio_informacions');
        $this->upColumn('predio_avaluos');
        $this->upColumn('predio_propietarios');
    }

    public function down(): void
    {
        $this->downColumn('predios');
        $this->downColumn('predio_informacions');
        $this->downColumn('predio_avaluos');
        $this->downColumn('predio_propietarios');
    }
};
