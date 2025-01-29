<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function upColumn(string $table, ?array $unique = null, ?array $foreign = null): void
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

            Schema::table($table, function (Blueprint $table) use ($unique, $foreign) {
                if ($unique) {
                    if ($foreign) {
                        foreach ($foreign as $column) {
                            $table->dropForeign([$column['name']]);
                        }
                    }

                    $table->dropUnique($unique);

                    if ($foreign) {
                        foreach ($foreign as $column) {
                            $table->foreign($column['name'])->references($column['references'] ?? 'id')->on($column['on'])->onDelete($column['onDelete'] ?? 'restrict');
                        }
                    }
                }

                $table->dropColumn('cancelado');

                if ($unique) {
                    $table->unique(array_merge($unique, ['deleted_at']));
                }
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
        $this->upColumn('predios', ['codigo_catastro']);
        $this->upColumn('predio_informacions', ['predio_id', 'created_at'], [['name' => 'predio_id', 'on' => 'predios']]);
        $this->upColumn('predio_avaluos', ['predio_id', 'vigencia'], [['name' => 'predio_id', 'on' => 'predios']]);
        $this->upColumn('predio_propietarios', ['predio_id', 'orden', 'created_at'], [['name' => 'predio_id', 'on' => 'predios']]);
    }

    public function down(): void
    {
        $this->downColumn('predios');
        $this->downColumn('predio_informacions');
        $this->downColumn('predio_avaluos');
        $this->downColumn('predio_propietarios');
    }
};
