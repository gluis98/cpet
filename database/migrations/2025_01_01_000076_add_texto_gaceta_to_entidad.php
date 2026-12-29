<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entidad', 'texto_gaceta')) {
            Schema::table('entidad', function (Blueprint $table) {
                $column = $table->text('texto_gaceta')->nullable();
                if (Schema::hasColumn('entidad', 'fecha_gaceta')) {
                    $column->after('fecha_gaceta');
                } elseif (Schema::hasColumn('entidad', 'numero_gaceta')) {
                    $column->after('numero_gaceta');
                }
            });
        }

        $filas = DB::table('entidad')->whereNull('texto_gaceta')->get();
        foreach ($filas as $fila) {
            $numero = trim((string) ($fila->numero_gaceta ?? ''));
            if ($numero !== '' && preg_match('/\p{L}/u', $numero)) {
                DB::table('entidad')->where('id', $fila->id)->update([
                    'texto_gaceta' => $numero,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('entidad', 'texto_gaceta')) {
            Schema::table('entidad', function (Blueprint $table) {
                $table->dropColumn('texto_gaceta');
            });
        }
    }
};
