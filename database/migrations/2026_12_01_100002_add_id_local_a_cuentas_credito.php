<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Agrega id_local a las tres tablas de la cuenta (cliente + local).
 * Relleno:
 *   creditos.id_local          = ventas.id_local de su venta
 *   credito_intereses.id_local = creditos.id_local
 *   abonos_credito.id_local    = local de los creditos a los que aplica (si todos son del mismo local),
 *                                de lo contrario el local de su caja.
 * Si queda alguna fila sin local, la migracion se detiene ANTES de poner NOT NULL.
 * Nota: en MariaDB el DDL no es transaccional; si falla, ejecutar migrate:rollback --step=1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('creditos', function (Blueprint $table) {
            $table->unsignedBigInteger('id_local')->nullable()->after('id_cliente');
        });
        Schema::table('abonos_credito', function (Blueprint $table) {
            $table->unsignedBigInteger('id_local')->nullable()->after('id_cliente');
        });
        Schema::table('credito_intereses', function (Blueprint $table) {
            $table->unsignedBigInteger('id_local')->nullable()->after('id_credito');
        });

        DB::statement('UPDATE creditos cr JOIN ventas v ON v.id = cr.id_venta SET cr.id_local = v.id_local');

        DB::statement('UPDATE credito_intereses ci JOIN creditos cr ON cr.id = ci.id_credito SET ci.id_local = cr.id_local');

        DB::statement(
            'UPDATE abonos_credito ab
             JOIN (
                 SELECT ad.id_abono, MIN(cr.id_local) AS loc, COUNT(DISTINCT cr.id_local) AS n
                 FROM abono_detalles ad
                 JOIN creditos cr ON cr.id = ad.id_credito
                 GROUP BY ad.id_abono
             ) x ON x.id_abono = ab.id AND x.n = 1
             SET ab.id_local = x.loc'
        );

        DB::statement(
            'UPDATE abonos_credito ab
             JOIN cajas ca ON ca.id = ab.id_caja
             SET ab.id_local = ca.id_local
             WHERE ab.id_local IS NULL'
        );

        foreach (['creditos', 'abonos_credito', 'credito_intereses'] as $tabla) {
            $faltan = DB::table($tabla)->whereNull('id_local')->count();
            if ($faltan > 0) {
                throw new RuntimeException("La tabla {$tabla} tiene {$faltan} filas sin id_local. Revisar antes de continuar.");
            }
        }

        DB::statement('ALTER TABLE creditos MODIFY id_local BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE abonos_credito MODIFY id_local BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE credito_intereses MODIFY id_local BIGINT UNSIGNED NOT NULL');

        Schema::table('creditos', function (Blueprint $table) {
            $table->foreign('id_local', 'creditos_id_local_foreign')->references('id')->on('local');
            $table->index(['id_cliente', 'id_local', 'estado'], 'creditos_cliente_local_estado_idx');
        });
        Schema::table('abonos_credito', function (Blueprint $table) {
            $table->foreign('id_local', 'abonos_credito_id_local_foreign')->references('id')->on('local');
            $table->index(['id_cliente', 'id_local', 'estado'], 'abonos_cliente_local_estado_idx');
        });
        Schema::table('credito_intereses', function (Blueprint $table) {
            $table->foreign('id_local', 'credito_intereses_id_local_foreign')->references('id')->on('local');
            $table->index('id_local', 'credito_intereses_id_local_idx');
        });
    }

    public function down(): void
    {
        Schema::table('credito_intereses', function (Blueprint $table) {
            $table->dropForeign('credito_intereses_id_local_foreign');
            $table->dropIndex('credito_intereses_id_local_idx');
            $table->dropColumn('id_local');
        });
        Schema::table('abonos_credito', function (Blueprint $table) {
            $table->dropForeign('abonos_credito_id_local_foreign');
            $table->dropIndex('abonos_cliente_local_estado_idx');
            $table->dropColumn('id_local');
        });
        Schema::table('creditos', function (Blueprint $table) {
            $table->dropForeign('creditos_id_local_foreign');
            $table->dropIndex('creditos_cliente_local_estado_idx');
            $table->dropColumn('id_local');
        });
    }
};
