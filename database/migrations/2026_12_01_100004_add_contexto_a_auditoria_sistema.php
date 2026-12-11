<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Contexto de auditoria: permite que el visor muestre el cliente tambien en los UPDATE,
 * donde el JSON solo trae los campos modificados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria_sistema', function (Blueprint $table) {
            $table->unsignedBigInteger('id_cliente')->nullable()->after('registro_id');
            $table->unsignedBigInteger('id_local')->nullable()->after('id_cliente');
            $table->index('id_cliente', 'auditoria_id_cliente_idx');
            $table->index('id_local', 'auditoria_id_local_idx');
        });
    }

    public function down(): void
    {
        Schema::table('auditoria_sistema', function (Blueprint $table) {
            $table->dropIndex('auditoria_id_cliente_idx');
            $table->dropIndex('auditoria_id_local_idx');
            $table->dropColumn(['id_cliente', 'id_local']);
        });
    }
};
