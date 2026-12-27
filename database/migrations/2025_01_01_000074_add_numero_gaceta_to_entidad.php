<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entidad', 'numero_gaceta')) {
            Schema::table('entidad', function (Blueprint $table) {
                $table->string('numero_gaceta', 100)->nullable()->after('rrhh');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('entidad', 'numero_gaceta')) {
            Schema::table('entidad', function (Blueprint $table) {
                $table->dropColumn('numero_gaceta');
            });
        }
    }
};
