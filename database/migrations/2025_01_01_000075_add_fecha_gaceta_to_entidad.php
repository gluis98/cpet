<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entidad', 'fecha_gaceta')) {
            Schema::table('entidad', function (Blueprint $table) {
                $table->date('fecha_gaceta')->nullable()->after('numero_gaceta');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('entidad', 'fecha_gaceta')) {
            Schema::table('entidad', function (Blueprint $table) {
                $table->dropColumn('fecha_gaceta');
            });
        }
    }
};
