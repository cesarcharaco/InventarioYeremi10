<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * registrado_en: hora REAL de registro del abono (created_at es la fecha escrita por el usuario).
 * Sirve para la ventana de 48 horas de edicion y anulacion.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE abonos_credito ADD COLUMN registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
        DB::statement('UPDATE abonos_credito SET registrado_en = COALESCE(updated_at, created_at, registrado_en)');
    }

    public function down(): void
    {
        Schema::table('abonos_credito', function ($table) {
            $table->dropColumn('registrado_en');
        });
    }
};
